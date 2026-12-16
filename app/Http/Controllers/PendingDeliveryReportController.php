<?php

namespace App\Http\Controllers;

use App\Exports\PendingDeliveryExport;
use App\Services\PendingDeliveryDashboard;
use App\Services\PendingDeliveryPdf;
use App\Services\PendingDeliveryReport;
use App\Support\BoliviaDepartments;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class PendingDeliveryReportController extends Controller
{
    public function __construct(private readonly PendingDeliveryReport $report) {}

    public function index(Request $request)
    {
        $data = $this->data($request);
        $data['dashboard'] = PendingDeliveryDashboard::summarize($data['sections'], $data['filters']);
        $pages = $request->only(['page', 'page_ems', 'page_express']);
        foreach ($data['sections'] as $key => $section) {
            $pageName = $key === 'contratos' ? 'page' : 'page_'.$key;
            $rows = $section['rows'];
            $perPage = 30;
            $lastPage = max(1, (int) ceil($rows->count() / $perPage));
            $page = min(LengthAwarePaginator::resolveCurrentPage($pageName), $lastPage);
            $data['sections'][$key]['rows'] = new LengthAwarePaginator($rows->forPage($page, $perPage), $rows->count(), $perPage, $page, [
                'path' => $request->url(), 'query' => $data['filters'] + $pages,
                'pageName' => $pageName, 'fragment' => $key,
            ]);
        }

        return view('reportes.pendientes-entrega', $data + [
            'departments' => $request->user()->isSuperAdmin() ? BoliviaDepartments::LABELS : [],
            'services' => PendingDeliveryReport::SERVICES,
        ]);
    }

    public function excel(Request $request)
    {
        $data = $this->data($request);

        return Excel::download(new PendingDeliveryExport($data), $data['filename'].'.xlsx');
    }

    public function pdf(Request $request)
    {
        $data = $this->data($request);

        return response((new PendingDeliveryPdf)->render($data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$data['filename'].'.pdf"',
        ]);
    }

    private function data(Request $request): array
    {
        $admin = $request->user()->isSuperAdmin();
        $department = BoliviaDepartments::forLocation($request->user()->ciudad);
        abort_unless($admin || $department, 403, 'Tu cuenta necesita un departamento asignado.');

        if ($request->hasAny(['desde', 'hasta', 'departamento', 'servicio'])) {
            Gate::authorize('feature.reportes.pendientes-entrega.search');
        }

        $filters = array_filter($request->validate([
            'servicio' => ['nullable', Rule::in(array_keys(PendingDeliveryReport::SERVICES))],
            'desde' => ['nullable', 'required_with:hasta', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'required_with:desde', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'departamento' => $admin ? ['nullable', Rule::in(array_keys(BoliviaDepartments::LABELS))] : ['exclude'],
        ], [
            'servicio.in' => 'Selecciona un servicio válido.',
            'desde.required_with' => 'Indica el inicio del período.',
            'hasta.required_with' => 'Indica el fin del período.',
            'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'departamento.in' => 'Selecciona un departamento válido.',
        ]));

        $data = $this->report->build(
            $admin ? ($filters['departamento'] ?? null) : $department,
            $filters['desde'] ?? null,
            $filters['hasta'] ?? null,
            $filters['servicio'] ?? null,
        );

        return $data + [
            'filters' => $filters,
            'filename' => 'pendientes-entrega-'.($filters['servicio'] ?? 'todos').'-'.Str::slug($data['departmentLabel']).'-'.now()->toDateString(),
        ];
    }
}
