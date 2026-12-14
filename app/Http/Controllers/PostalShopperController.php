<?php

namespace App\Http\Controllers;

use App\Models\PaqueteIntPostalShepper;
use App\Models\Estado;
use App\Models\Evento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Throwable;

class PostalShopperController extends Controller
{
    private const DESTINOS = [
        'LA PAZ',
        'SANTA CRUZ',
        'COBIJA',
        'TRINIDAD',
        'TARIJA',
        'SUCRE',
        'ORURO',
        'COCHABAMBA',
        'POTOSI',
    ];

    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 403);

        $origen = strtoupper(trim((string) $user->ciudad));
        if ($origen === '') {
            $origen = strtoupper(trim((string) $user->name));
        }

        $destinos = self::DESTINOS;
        $userId = (int) $user->id;

        return view('internacional.postal-shopper', compact('origen', 'destinos', 'userId'));
    }

    public function import(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'archivo' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv'],
        ]);

        try {
            $spreadsheet = IOFactory::load($validated['archivo']->getRealPath());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'No se pudo leer el archivo. Verifica que sea un Excel válido (.xlsx, .xls) o CSV.',
            ], 422);
        }

        $sheet = $spreadsheet->getActiveSheet();
        $columnCount = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $lastRow = $sheet->getHighestDataRow();
        $aliases = [
            'S10' => 'codigo',
            'CODIGO' => 'codigo',
            'CODIGO S10' => 'codigo',
            'PZAS' => 'cantidad',
            'PIEZAS' => 'cantidad',
            'CANTIDAD' => 'cantidad',
            'KG' => 'peso',
            'PESO KG' => 'peso',
            'PESO' => 'peso',
            'DESTINO' => 'destino',
            'PROVINCIA' => 'destino',
            'DEPARTAMENTO' => 'destino',
            'CIUDAD' => 'provincia',
            'MUNICIPIO' => 'provincia',
            'LOCALIDAD' => 'provincia',
            'DIRECCION DE ORIGEN' => 'direccion_de_origen',
            'ORIGIN ADDRESS' => 'direccion_de_origen',
            'DIRECCION DEL DESTINATARIO' => 'direccion_destinatario',
            'DIRECCION DE DESTINATARIO' => 'direccion_destinatario',
            'DIRECCION DESTINATARIO' => 'direccion_destinatario',
            'DIRECCION' => 'direccion_destinatario',
            'ADDRESS' => 'direccion_destinatario',
        ];

        $headerRow = null;
        $columns = [];
        for ($row = 1; $row <= min($lastRow, 30); $row++) {
            $candidate = [];
            for ($column = 1; $column <= $columnCount; $column++) {
                $header = $this->normalizeHeader((string) $sheet->getCell([$column, $row])->getFormattedValue());
                if (isset($aliases[$header]) && !isset($candidate[$aliases[$header]])) {
                    $candidate[$aliases[$header]] = $column;
                }
            }

            if (isset($candidate['codigo'], $candidate['peso'], $candidate['destino'])) {
                $headerRow = $row;
                $columns = $candidate;
                break;
            }
        }

        if ($headerRow === null) {
            return response()->json([
                'message' => 'No encontré las columnas obligatorias. El archivo debe incluir código S10, peso en Kg y destino o provincia.',
            ], 422);
        }

        $user = $request->user();
        abort_unless($user, 403);
        $origen = strtoupper(trim((string) $user->ciudad));
        if ($origen === '') {
            $origen = strtoupper(trim((string) $user->name));
        }

        $items = [];
        $warnings = [];
        $seenCodes = [];
        for ($row = $headerRow + 1; $row <= $lastRow; $row++) {
            $values = [];
            foreach ($columns as $field => $column) {
                $values[$field] = trim((string) $sheet->getCell([$column, $row])->getFormattedValue());
            }

            if (count(array_filter($values, fn ($value) => $value !== '')) === 0) {
                continue;
            }

            $code = strtoupper((string) preg_replace('/\s+/', '', $values['codigo'] ?? ''));
            $destination = $this->normalizeDestination($values['destino'] ?? '');
            $weight = $this->parseWeight($values['peso'] ?? '');
            $rowErrors = [];

            if ($code === '') {
                $rowErrors[] = 'falta el código S10';
            }
            if ($destination === null) {
                $rowErrors[] = 'el destino/provincia no coincide con las oficinas disponibles';
            }
            if ($weight === null || $weight <= 0) {
                $rowErrors[] = 'falta un peso válido en Kg';
            }

            if ($rowErrors !== []) {
                $warnings[] = 'Fila '.$row.': '.implode(', ', $rowErrors).'.';
                continue;
            }
            if (isset($seenCodes[$code])) {
                $warnings[] = 'Fila '.$row.': código repetido en el Excel ('.$code.').';
                continue;
            }
            $seenCodes[$code] = true;

            $quantity = filter_var($values['cantidad'] ?? null, FILTER_VALIDATE_INT);
            $items[] = [
                'codigo' => $code,
                'origen' => $origen,
                'destino' => $destination,
                'destino_original' => $destination,
                'peso' => round($weight, 3),
                'cantidad' => $quantity !== false && $quantity !== null && $quantity > 0 ? $quantity : null,
                'direccion_de_origen' => $this->nullableUppercase($values['direccion_de_origen'] ?? null),
                'direccion_destinatario' => $this->nullableUppercase($values['direccion_destinatario'] ?? null),
                'provincia' => $this->nullableUppercase($values['provincia'] ?? null),
            ];
        }

        return response()->json([
            'items' => $items,
            'warnings' => $warnings,
            'imported' => count($items),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.codigo' => ['required', 'string', 'max:255'],
            'items.*.origen' => ['nullable', 'string', 'max:255'],
            'items.*.destino' => ['required', 'string', Rule::in(self::DESTINOS)],
            'items.*.peso' => ['required', 'numeric', 'min:0.001'],
            'items.*.cantidad' => ['nullable', 'integer', 'min:1'],
            'items.*.direccion_de_origen' => ['nullable', 'string', 'max:255'],
            'items.*.direccion_destinatario' => ['nullable', 'string', 'max:255'],
            'items.*.provincia' => ['nullable', 'string', 'max:255'],
        ]);

        $origen = strtoupper(trim((string) $user->ciudad));
        if ($origen === '') {
            $origen = strtoupper(trim((string) $user->name));
        }

        $items = collect($validated['items'])->map(function (array $item) use ($origen): array {
            return [
                'codigo' => strtoupper((string) preg_replace('/\s+/', '', trim($item['codigo']))),
                'origen' => $origen,
                'destino' => strtoupper(trim($item['destino'])),
                'destino_original' => strtoupper(trim($item['destino'])),
                'peso' => (float) $item['peso'],
                'cantidad' => $item['cantidad'] ?? null,
                'direccion_de_origen' => $this->nullableUppercase($item['direccion_de_origen'] ?? null),
                'direccion_destinatario' => $this->nullableUppercase($item['direccion_destinatario'] ?? null),
                'provincia' => $this->nullableUppercase($item['provincia'] ?? null),
            ];
        })->values();

        if ($items->contains(fn (array $item): bool => $item['codigo'] === '' || $item['origen'] === '' || $item['destino'] === '')) {
            return response()->json(['message' => 'Completa codigo, origen y destino en todos los registros.'], 422);
        }

        $duplicateCodes = $items->groupBy('codigo')->filter(fn ($group) => $group->count() > 1)->keys()->all();
        if ($duplicateCodes !== []) {
            return response()->json([
                'message' => 'Hay codigos repetidos en la prelista: '.implode(', ', $duplicateCodes),
            ], 422);
        }

        $codes = $items->pluck('codigo')->all();
        $existingCodes = PaqueteIntPostalShepper::query()
            ->whereIn(DB::raw('trim(upper(codigo))'), $codes)
            ->pluck('codigo')
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->unique()
            ->values();

        if ($existingCodes->isNotEmpty()) {
            return response()->json([
                'message' => 'Estos codigos ya estan registrados: '.$existingCodes->implode(', '),
            ], 422);
        }

        $estadoAlmacenId = (int) (Estado::query()
            ->whereRaw('trim(upper(nombre_estado)) = ?', ['ALMACEN'])
            ->value('id') ?? 0);
        if ($estadoAlmacenId <= 0) {
            return response()->json(['message' => 'No existe el estado ALMACEN en la tabla estados.'], 422);
        }

        $eventoRegistroId = (int) Evento::query()->firstOrCreate([
            'nombre_evento' => 'REGISTRO POSTAL SHOPPER',
        ])->id;

        $created = DB::transaction(function () use ($items, $user, $estadoAlmacenId, $eventoRegistroId) {
            return $items->map(function (array $item) use ($user, $estadoAlmacenId, $eventoRegistroId) {
                $package = PaqueteIntPostalShepper::query()->create($item + [
                    'user_id' => (int) $user->id,
                    'estados_id' => $estadoAlmacenId,
                ]);

                DB::table('eventos_postal_shopper')->insert([
                    'codigo' => (string) $package->codigo,
                    'evento_id' => $eventoRegistroId,
                    'user_id' => (int) $user->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return [
                    'id' => (int) $package->id,
                    'codigo' => (string) $package->codigo,
                ];
            });
        });

        return response()->json([
            'success' => true,
            'message' => 'Se registraron '.$created->count().' paquete(s) Postal Shopper correctamente.',
            'items' => $created->values()->all(),
        ]);
    }

    private function nullableUppercase(?string $value): ?string
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized === '' ? null : $normalized;
    }

    private function normalizeHeader(string $value): string
    {
        $value = Str::ascii(strtoupper(trim($value)));

        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', $value));
    }

    private function normalizeDestination(string $value): ?string
    {
        $normalized = $this->normalizeHeader($value);
        $destinations = [
            'LA PAZ' => 'LA PAZ',
            'SANTA CRUZ' => 'SANTA CRUZ',
            'SANTA CRUZ DE LA SIERRA' => 'SANTA CRUZ',
            'COBIJA' => 'COBIJA',
            'PANDO' => 'COBIJA',
            'TRINIDAD' => 'TRINIDAD',
            'BENI' => 'TRINIDAD',
            'TARIJA' => 'TARIJA',
            'SUCRE' => 'SUCRE',
            'CHUQUISACA' => 'SUCRE',
            'ORURO' => 'ORURO',
            'COCHABAMBA' => 'COCHABAMBA',
            'POTOSI' => 'POTOSI',
        ];

        return $destinations[$normalized] ?? null;
    }

    private function parseWeight(string $value): ?float
    {
        $value = trim(str_replace(',', '.', $value));
        if ($value === '' || !is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }
}
