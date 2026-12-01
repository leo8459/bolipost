<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireCatastroAccess;
use App\Models\CatastroTerreno;
use App\Models\CatastroZona;
use App\Support\CatastroBarrios;
use App\Support\CatastroMunicipios;
use App\Support\ChasquiCartero;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as DataValidator;

class CatastroController extends Controller
{
    public function index(Request $request): View
    {
        if (! RequireCatastroAccess::isUnlocked($request)) {
            return view('catastro.unlock', ['configurado' => filled(config('catastro.password_hash'))]);
        }

        $municipios = CatastroMunicipios::catalogo();
        $usuario = $request->user();
        $regional = filled($usuario->ciudad) ? $usuario->ciudad : ($usuario->regionalesLista()[0] ?? null);

        return view('catastro.index', [
            'municipios' => $municipios,
            'departamentoInicial' => CatastroMunicipios::departamentoParaRegional($municipios, $regional),
            'tileUrl' => config('catastro.tile_url'),
        ]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:72']]);
        abort_unless(filled(config('catastro.password_hash')), 403);

        if (! password_verify($data['password'], config('catastro.password_hash'))) {
            return back()->withErrors(['password' => 'La contraseña del catastro es incorrecta.']);
        }

        RequireCatastroAccess::unlock($request);

        return redirect()->route('catastro.index');
    }

    public function lock(Request $request): RedirectResponse
    {
        RequireCatastroAccess::lock($request);

        return redirect()->route('catastro.index');
    }

    public function registros(): JsonResponse
    {
        return response()->json([
            'zonas' => CatastroZona::query()->with('carteros')->orderBy('nombre')->get(),
            'terrenos' => CatastroTerreno::query()->orderBy('nombre')->get(),
            'carteros' => ChasquiCartero::usuariosHabilitados()->orderBy('name')->get(['id', 'name', 'ciudad']),
        ]);
    }

    public function guardarZona(Request $request, ?int $id = null): JsonResponse
    {
        $zona = $id === null ? new CatastroZona : CatastroZona::query()->findOrFail($id);
        $municipio = $zona->exists ? $zona->municipio : $request->input('municipio');
        $nombreUnico = Rule::unique('catastro_zonas', 'nombre')->where('municipio', is_string($municipio) ? $municipio : '');

        if ($zona->exists) {
            $nombreUnico->ignore($zona);
        }

        $data = $this->validar($request, [
            'municipio' => $zona->exists ? ['required', 'string', Rule::in([$municipio])] : $this->reglaMunicipio(),
            'nombre' => ['required', 'string', 'max:120', $nombreUnico],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'barrio_ids' => ['sometimes', 'array', 'list', 'prohibits:geometria'],
            'barrio_ids.*' => ['required', 'string', 'max:80', 'distinct'],
            'cartero_ids' => ['sometimes', 'array', 'list'],
            'cartero_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], $zona->geometria);
        $carteroIds = $data['cartero_ids'] ?? null;
        $barrioIds = $data['barrio_ids'] ?? null;
        unset($data['cartero_ids'], $data['barrio_ids']);

        try {
            $zona = DB::transaction(function () use ($id, $zona, $data, $carteroIds, $barrioIds): CatastroZona {
                if ($id !== null) {
                    $zona = CatastroZona::query()->lockForUpdate()->findOrFail($id);
                }

                if ($carteroIds !== null) {
                    $anteriores = $zona->exists ? $zona->carteros()->pluck('users.id')->all() : [];
                    $nuevos = array_diff($carteroIds, $anteriores);
                    if ($nuevos && ChasquiCartero::usuariosHabilitados()->whereKey(array_values($nuevos))->count() !== count($nuevos)) {
                        throw ValidationException::withMessages(['cartero_ids' => 'Selecciona carteros habilitados en BoliPost.']);
                    }
                }

                if ($barrioIds !== null) {
                    $data['barrios_referencia'] = CatastroBarrios::componentes($data['municipio'], $barrioIds, $zona->barrios_referencia ?? []);
                    if ($barrioIds) {
                        $data['geometria'] = null;
                    }
                } elseif (! empty($data['geometria'])) {
                    $data['barrios_referencia'] = [];
                }

                $zona->fill($data)->save();
                if ($carteroIds !== null) {
                    $zona->carteros()->sync($carteroIds);
                }

                return $zona->load('carteros');
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nombre' => 'Ya existe una zona con ese nombre en el municipio.']);
        }

        return response()->json($zona);
    }

    public function guardarTerreno(Request $request, ?int $id = null): JsonResponse
    {
        $terreno = $id === null ? new CatastroTerreno : CatastroTerreno::query()->findOrFail($id);
        $municipio = $request->input('municipio');
        $data = $this->validar($request, [
            'municipio' => $this->reglaMunicipio(),
            'zona_id' => ['nullable', 'integer', Rule::exists('catastro_zonas', 'id')
                ->where('municipio', is_string($municipio) ? $municipio : '')],
            'zona_referencia' => ['bail', 'nullable', 'string', 'max:80', 'prohibits:zona_id',
                function (string $attribute, string $value, \Closure $fail) use ($municipio): void {
                    $catalogo = CatastroBarrios::catalogo();
                    if (! isset($catalogo[$value]) || $catalogo[$value]['municipio'] !== $municipio) {
                        $fail('Selecciona un barrio del municipio indicado.');
                    }
                }],
            'nombre' => ['required', 'string', 'max:160'],
            'codigo_catastral' => ['nullable', 'string', 'max:80'],
            'direccion' => ['nullable', 'string', 'max:250'],
            'superficie_m2' => ['nullable', 'numeric', 'between:0.01,999999999999.99'],
            'latitud' => ['nullable', 'required_without:geometria', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_without:geometria', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'observaciones' => ['nullable', 'string', 'max:4000'],
            'campos' => ['nullable', 'array', 'list', 'max:30'],
            'campos.*' => ['required', 'array:nombre,valor'],
            'campos.*.nombre' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'campos.*.valor' => ['nullable', 'string', 'max:600'],
        ], $terreno->geometria);

        if (array_key_exists('zona_id', $data) || array_key_exists('zona_referencia', $data)) {
            $data += ['zona_id' => null, 'zona_referencia' => null];
        } elseif ($terreno->exists && $municipio !== $terreno->municipio) {
            $data += ['zona_id' => null, 'zona_referencia' => null];
        }
        $terreno->fill($data)->save();

        return response()->json($terreno);
    }

    private function reglaMunicipio(): array
    {
        return ['required', 'string', Rule::in(array_column(CatastroMunicipios::catalogo(), 'codigo'))];
    }

    private function validar(Request $request, array $rules, ?array $perimetroAnterior): array
    {
        return Validator::make($request->all(), $rules + [
            'geometria' => ['nullable', 'array', 'list', 'between:3,500'],
            'geometria.*' => ['required', 'array:lat,lng'],
            'geometria.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'geometria.*.lng' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'municipio.in' => 'Selecciona un municipio válido.',
            'zona_id.exists' => 'Selecciona una zona del municipio indicado.',
            'nombre.unique' => 'Ya existe una zona con ese nombre en el municipio.',
            'barrio_ids.prohibits' => 'Elige barrios para combinar o guarda el perímetro dibujado.',
            'latitud.required_without' => 'Indica la latitud y longitud o dibuja un perímetro.',
            'longitud.required_without' => 'Indica la latitud y longitud o dibuja un perímetro.',
            'geometria.between' => 'El perímetro debe tener entre 3 y 500 vértices.',
            'campos.*.nombre.distinct' => 'Cada campo adicional debe tener un nombre diferente.',
        ])->after(function (DataValidator $validator) use ($request, $perimetroAnterior): void {
            $vertices = $request->input('geometria');
            if ($validator->errors()->isNotEmpty() || ! $vertices) {
                return;
            }

            $origen = $vertices[0];
            $area = 0;
            $puntos = [];
            foreach ($vertices as $indice => $punto) {
                $siguiente = $vertices[($indice + 1) % count($vertices)];
                $area += ($punto['lng'] - $origen['lng']) * ($siguiente['lat'] - $origen['lat'])
                    - ($siguiente['lng'] - $origen['lng']) * ($punto['lat'] - $origen['lat']);
                $puntos[] = sprintf('%.7F,%.7F', $punto['lat'], $punto['lng']);
            }

            if (abs($area) < 1e-14 || count(array_unique($puntos)) !== count($vertices)) {
                $validator->errors()->add('geometria', 'Dibuja un perímetro con área y vértices diferentes.');
            } elseif ($vertices != $perimetroAnterior && $this->perimetroTieneCruces($vertices)) {
                $validator->errors()->add('geometria', 'Ajusta el perímetro para que sus lados no se crucen.');
            }
        })->validate();
    }

    private function perimetroTieneCruces(array $vertices): bool
    {
        $puntos = array_map(fn (array $punto): array => [
            (int) round($punto['lng'] * 1e7),
            (int) round($punto['lat'] * 1e7),
        ], $vertices);
        $giro = static fn (array $a, array $b, array $c): int => (
            ($b[0] - $a[0]) * ($c[1] - $a[1]) - ($b[1] - $a[1]) * ($c[0] - $a[0])
        ) <=> 0;
        $entre = static fn (array $p, array $a, array $b): bool => min($a[0], $b[0]) <= $p[0] && $p[0] <= max($a[0], $b[0])
            && min($a[1], $b[1]) <= $p[1] && $p[1] <= max($a[1], $b[1]);

        $total = count($puntos);
        for ($i = 0; $i < $total - 2; $i++) {
            $a = $puntos[$i];
            $b = $puntos[$i + 1];
            $limite = $i === 0 ? $total - 1 : $total;
            for ($j = $i + 2; $j < $limite; $j++) {
                $c = $puntos[$j];
                $d = $puntos[($j + 1) % $total];
                [$abc, $abd, $cda, $cdb] = [$giro($a, $b, $c), $giro($a, $b, $d), $giro($c, $d, $a), $giro($c, $d, $b)];
                if (($abc * $abd < 0 && $cda * $cdb < 0)
                    || ($abc === 0 && $entre($c, $a, $b)) || ($abd === 0 && $entre($d, $a, $b))
                    || ($cda === 0 && $entre($a, $c, $d)) || ($cdb === 0 && $entre($b, $c, $d))) {
                    return true;
                }
            }
        }

        return false;
    }
}
