<?php

namespace App\Http\Controllers;

use App\Exports\RegionalOperationsExport;
use App\Services\RegionalOperationsReport;
use App\Support\BoliviaDepartments;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class RegionalOperationsReportController extends Controller
{
    public function __construct(private readonly RegionalOperationsReport $report) {}

    public function index(Request $request)
    {
        return view('reportes.operacion-regional', [
            'report' => $this->reportData($request),
            'departments' => $request->user()->isSuperAdmin() ? BoliviaDepartments::LABELS : [],
            'canFilter' => $request->user()->can('feature.reportes.operacion-regional.search'),
        ]);
    }

    public function excel(Request $request)
    {
        $data = $this->downloadData($request);

        return Excel::download(new RegionalOperationsExport($data), $this->filename($data, 'xlsx'));
    }

    public function pdf(Request $request)
    {
        $data = $this->downloadData($request);

        return Pdf::loadView('reportes.operacion-regional-pdf', $data)
            ->setPaper('a4', 'landscape')
            ->download($this->filename($data, 'pdf'));
    }

    private function downloadData(Request $request): array
    {
        $data = $this->reportData($request);
        abort_if($data === null, 403, 'Tu cuenta necesita un departamento asignado para descargar este reporte.');

        return $data;
    }

    private function reportData(Request $request): ?array
    {
        $user = $request->user();
        $canSelectDepartment = $user->isSuperAdmin();
        $department = BoliviaDepartments::forLocation($user->ciudad);
        if (! $canSelectDepartment && $department === null) {
            return null;
        }

        if ($request->hasAny(['desde', 'hasta']) || ($canSelectDepartment && $request->has('departamento'))) {
            Gate::authorize('feature.reportes.operacion-regional.search');
        }

        $filters = $request->validate([
            'desde' => ['required_with:hasta', 'nullable', 'date_format:Y-m-d'],
            'hasta' => ['required_with:desde', 'nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'departamento' => $canSelectDepartment
                ? ['nullable', Rule::in(array_keys(BoliviaDepartments::LABELS))]
                : ['exclude'],
        ], [
            'desde.required_with' => 'Indica la fecha de inicio.',
            'hasta.required_with' => 'Indica la fecha de fin.',
            'desde.date_format' => 'Ingresa una fecha de inicio válida.',
            'hasta.date_format' => 'Ingresa una fecha de fin válida.',
            'hasta.after_or_equal' => 'La fecha de fin debe ser igual o posterior a la fecha de inicio.',
            'departamento.in' => 'Selecciona un departamento válido.',
        ]);
        $today = CarbonImmutable::today(RegionalOperationsReport::TIMEZONE);

        return $this->report->build(
            $canSelectDepartment ? ($filters['departamento'] ?? null) : $department,
            $filters['desde'] ?? $today->startOfMonth()->toDateString(),
            $filters['hasta'] ?? $today->toDateString(),
        );
    }

    private function filename(array $data, string $extension): string
    {
        return 'operacion-regional-'.Str::slug($data['departmentLabel']).'-'.$data['from'].'-'.$data['to'].'.'.$extension;
    }
}
