<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureRoutePermission;
use App\Models\AlertaEmpresa;
use App\Models\Empresa;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AlertaEmpresaController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $isEmpresaUser = $user?->hasRole('empresa') ?? false;
        $empresaId = $isEmpresaUser ? (int) ($user->empresa_id ?? 0) : null;

        $alertasQuery = AlertaEmpresa::query();

        if ($isEmpresaUser) {
            $alertasQuery
                ->whereNotNull('aprobada_at')
                ->whereHas('empresas', fn ($query) => $query->whereKey($empresaId))
                ->with([
                    'empresas' => fn ($query) => $query->whereKey($empresaId)->select('empresa.id', 'nombre', 'sigla'),
                    'lectores' => fn ($query) => $query->where('users.empresa_id', $empresaId)->select('users.id', 'name', 'empresa_id'),
                    'lectores.empresa:id,nombre,sigla',
                    'creador:id,name',
                    'aprobador:id,name',
                ])
                ->withCount(['lectores' => fn ($query) => $query->where('users.empresa_id', $empresaId)]);
        } else {
            $alertasQuery
                ->with([
                    'empresas:id,nombre,sigla',
                    'usuariosDestinatarios:id,name,email,empresa_id',
                    'creador:id,name',
                    'aprobador:id,name',
                    'lectores:id,name,empresa_id',
                    'lectores.empresa:id,nombre,sigla',
                ])
                ->withCount('lectores');
        }

        return view('alertas_empresa.index', [
            ...$this->recipientOptions($empresaId),
            'alertas' => $alertasQuery
                ->latest('created_at')
                ->paginate(15),
            'isEmpresaUser' => $isEmpresaUser,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->saveAlert($request);

        return redirect()->route('alertas-empresa.index')->with('success', 'La noticia fue guardada como pendiente. Revísala y apruébala para publicarla.');
    }

    public function edit(AlertaEmpresa $alertaEmpresa)
    {
        Gate::authorize('update', $alertaEmpresa);

        return view('alertas_empresa.edit', [
            ...$this->recipientOptions(),
            'alerta' => $alertaEmpresa->load(['empresas:id', 'usuariosDestinatarios:id']),
        ]);
    }

    public function update(Request $request, AlertaEmpresa $alertaEmpresa): RedirectResponse
    {
        Gate::authorize('update', $alertaEmpresa);

        $this->saveAlert($request, $alertaEmpresa);

        return redirect()->route('alertas-empresa.index')->with('success', 'La alerta fue actualizada.');
    }

    private function recipientOptions(?int $empresaId = null): array
    {
        $empresas = Empresa::query()->orderBy('nombre');
        if ($empresaId !== null) {
            $empresas->whereKey($empresaId);
        }

        return [
            'empresas' => $empresas->get(['id', 'nombre', 'sigla', 'codigo_cliente']),
            'usuariosSinEmpresa' => $empresaId !== null ? collect() : User::query()
                ->whereNull('empresa_id')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'empresa_id']),
        ];
    }

    private function saveAlert(Request $request, ?AlertaEmpresa $alertaEmpresa = null): void
    {
        $editing = $alertaEmpresa !== null;
        $errorBag = $editing ? 'editAlert' : 'createAlert';
        $validated = $request->validateWithBag($errorBag, [
            'titulo' => ['required', 'string', 'max:150'],
            'mensaje' => ['nullable', 'string', 'max:10000'],
            'empresa_ids' => ['nullable', 'array', 'required_without:user_ids'],
            'empresa_ids.*' => ['integer', 'distinct', 'exists:empresa,id'],
            'user_ids' => ['nullable', 'array', 'required_without:empresa_ids'],
            'user_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->whereNull('empresa_id')
                    ->whereNull('deleted_at')),
            ],
            'portada' => [$editing ? 'nullable' : 'required', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(10 * 1024)],
            'pdf' => ['nullable', File::types(['pdf'])->max(50 * 1024)],
            'vence_at' => $editing ? ['nullable', 'date'] : ['nullable', 'date', 'after:now'],
            ...($editing ? ['quitar_pdf' => ['sometimes', 'accepted', 'prohibits:pdf']] : []),
        ], [
            'empresa_ids.required_without' => 'Selecciona al menos una empresa o un usuario destinatario.',
            'user_ids.required_without' => 'Selecciona al menos una empresa o un usuario destinatario.',
            'user_ids.*.exists' => 'Uno de los usuarios seleccionados no existe o ya tiene una empresa asignada.',
            'portada.required' => 'La imagen de portada es obligatoria.',
            'portada.image' => 'La portada debe ser una imagen valida.',
            'pdf.mimes' => 'El documento adjunto debe ser PDF.',
            'vence_at.after' => 'La fecha de vencimiento debe ser posterior a la fecha actual.',
            'quitar_pdf.prohibits' => 'Puedes quitar el PDF o subir un archivo para reemplazarlo.',
        ]);

        $disk = Storage::disk('public');
        $portadaPath = $pdfPath = null;
        try {
            $portadaPath = $request->file('portada')?->store('alertas-empresa/portadas', 'public');
            $pdfPath = $request->file('pdf')?->store('alertas-empresa/documentos', 'public');

            if ($portadaPath === false || $pdfPath === false) {
                $failedFile = $portadaPath === false ? 'portada' : 'pdf';
                throw ValidationException::withMessages([
                    $failedFile => 'No se pudo guardar el archivo. Intenta subirlo de nuevo.',
                ])->errorBag($errorBag);
            }

            $replacedPaths = DB::transaction(function () use ($alertaEmpresa, $validated, $portadaPath, $pdfPath, $request): array {
                $alerta = $alertaEmpresa === null
                    ? new AlertaEmpresa(['creado_por' => $request->user()->id, 'publicada_at' => now()])
                    : AlertaEmpresa::query()->lockForUpdate()->findOrFail($alertaEmpresa->getKey());
                $previousPaths = array_filter([$alerta->portada_path, $alerta->pdf_path]);

                $alerta->fill([
                    'titulo' => trim($validated['titulo']),
                    'mensaje' => filled($validated['mensaje'] ?? null) ? trim($validated['mensaje']) : null,
                    'portada_path' => $portadaPath ?? $alerta->portada_path,
                    'pdf_path' => isset($validated['quitar_pdf']) ? null : ($pdfPath ?? $alerta->pdf_path),
                    'vence_at' => $validated['vence_at'] ?? null,
                ]);
                $alerta->save();

                $alerta->empresas()->sync($validated['empresa_ids'] ?? []);
                $alerta->usuariosDestinatarios()->sync($validated['user_ids'] ?? []);

                return array_diff($previousPaths, [$alerta->portada_path, $alerta->pdf_path]);
            });
        } catch (\Throwable $exception) {
            $disk->delete(array_filter([$portadaPath, $pdfPath]));
            throw $exception;
        }

        $disk->delete($replacedPaths);
    }

    public function approve(Request $request, AlertaEmpresa $alertaEmpresa): RedirectResponse
    {
        return DB::transaction(function () use ($request, $alertaEmpresa): RedirectResponse {
            $alerta = AlertaEmpresa::query()->lockForUpdate()->findOrFail($alertaEmpresa->getKey());

            if ($alerta->aprobada_at) {
                return redirect()->route('alertas-empresa.index')->with('success', 'La noticia ya estaba publicada.');
            }

            $validated = $request->validateWithBag('approveAlert', [
                'titulo' => ['required', 'string', 'max:150'],
                'mensaje' => ['nullable', 'string', 'max:10000'],
            ]);

            $alerta->update([
                'titulo' => trim($validated['titulo']),
                'mensaje' => filled($validated['mensaje'] ?? null) ? trim($validated['mensaje']) : null,
                'publicada_at' => now(),
                'aprobada_at' => now(),
                'aprobada_por' => $request->user()->id,
            ]);

            return redirect()->route('alertas-empresa.index')->with('success', 'La noticia fue corregida, aprobada y publicada para sus destinatarios.');
        });
    }

    public function destroy(AlertaEmpresa $alertaEmpresa): RedirectResponse
    {
        $paths = DB::transaction(function () use ($alertaEmpresa): array {
            $alerta = AlertaEmpresa::query()->lockForUpdate()->findOrFail($alertaEmpresa->getKey());
            Gate::authorize('delete', $alerta);

            $paths = array_filter([$alerta->portada_path, $alerta->pdf_path]);
            $alerta->delete();

            return $paths;
        });

        Storage::disk('public')->delete($paths);

        return redirect()->route('alertas-empresa.index')->with('success', 'La alerta fue eliminada.');
    }

    public function portada(Request $request, AlertaEmpresa $alertaEmpresa): StreamedResponse
    {
        if (Gate::denies('update', $alertaEmpresa)) {
            $this->authorizeRecipient($request, $alertaEmpresa, allowIndexAccess: true);
        }

        $disk = Storage::disk('public');
        $path = $alertaEmpresa->portada_path;
        abort_unless($disk->exists($path), 404);

        if ($request->boolean('descargar')) {
            $extension = pathinfo($path, PATHINFO_EXTENSION);
            $filename = 'alerta-'.$alertaEmpresa->id.($extension === '' ? '' : '.'.$extension);

            return $disk->download($path, $filename, ['X-Content-Type-Options' => 'nosniff']);
        }

        return $disk->response($path, null, [
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function pdf(Request $request, AlertaEmpresa $alertaEmpresa): StreamedResponse
    {
        if (Gate::denies('update', $alertaEmpresa)) {
            $this->authorizeRecipient($request, $alertaEmpresa);
        }
        abort_if(blank($alertaEmpresa->pdf_path) || ! Storage::disk('public')->exists($alertaEmpresa->pdf_path), 404);

        return Storage::disk('public')->response($alertaEmpresa->pdf_path, 'alerta-'.$alertaEmpresa->id.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function markAsRead(Request $request, AlertaEmpresa $alertaEmpresa): RedirectResponse
    {
        $this->authorizeRecipient($request, $alertaEmpresa, false);

        DB::table('alerta_empresa_lecturas')->updateOrInsert(
            ['alerta_empresa_id' => $alertaEmpresa->id, 'user_id' => $request->user()->id],
            ['leida_at' => now()]
        );

        return back()->with('success', 'Alerta marcada como vista.');
    }

    public function reporteVistas(Request $request, AlertaEmpresa $alertaEmpresa): Response
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $user->can('feature.alertas-empresa.print-readers'), 403);
        abort_unless($alertaEmpresa->aprobada_at, 404, 'La alerta todavía no fue publicada.');

        $lectores = $alertaEmpresa->lectores()->with('empresa:id,nombre,sigla');

        if ($user->hasRole('empresa')) {
            $this->authorizeRecipient($request, $alertaEmpresa, false);
            $lectores->where('users.empresa_id', $user->empresa_id);
        }

        $alertaEmpresa->setRelation('lectores', $lectores->get(['users.id', 'name', 'empresa_id']));
        $alertaEmpresa->load('aprobador:id,name');

        return Pdf::loadView('alertas_empresa.reporte-vistas-pdf', [
            'alerta' => $alertaEmpresa,
            'gruposLectores' => $alertaEmpresa->lectoresAgrupadosPorEmpresa(),
            'generatedAt' => now(),
        ])->setPaper('letter', 'portrait')
            ->download('reporte-vistas-alerta-'.$alertaEmpresa->id.'.pdf');
    }

    private function authorizeRecipient(
        Request $request,
        AlertaEmpresa $alertaEmpresa,
        bool $allowManager = true,
        bool $allowIndexAccess = false,
    ): void {
        $user = $request->user();
        $isManager = $allowManager
            && ! $user->hasRole('empresa')
            && ($user->isSuperAdmin() || $user->can('feature.alertas-empresa.manage'));
        $isCompanyRecipient = $user->empresa_id
            && $alertaEmpresa->empresas()->whereKey($user->empresa_id)->exists();
        $isIndividualRecipient = ! $user->empresa_id
            && $alertaEmpresa->usuariosDestinatarios()->whereKey($user->id)->exists();
        $isRecipient = $alertaEmpresa->aprobada_at !== null
            && ($isCompanyRecipient || $isIndividualRecipient);

        if ($isManager || $isRecipient) {
            return;
        }

        if ($allowIndexAccess && ! $user->hasRole('empresa')) {
            $denialReason = app(EnsureRoutePermission::class)->denialReason($request, 'alertas-empresa.index');
            abort_if($denialReason !== null, 403);

            return;
        }

        abort(403);
    }
}
