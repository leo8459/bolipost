<?php

namespace App\Http\Controllers;

use App\Exports\SystemUsageMetricsExport;
use App\Services\SystemUsageMetricsPowerPointExporter;
use App\Services\SystemUsageMetricsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class SystemUsageMetricsController extends Controller
{
    public function __construct(
        private readonly SystemUsageMetricsService $metrics,
        private readonly SystemUsageMetricsPowerPointExporter $powerPoint,
    ) {}

    public function index(Request $request)
    {
        $data = $this->reportData($request);

        return view('sistemas.metricas-uso.index', $data);
    }

    public function exportPdf(Request $request)
    {
        $data = $this->reportData($request);
        $filename = $this->filename($data['report']['period'], 'pdf');

        return Pdf::loadView('sistemas.metricas-uso.report-pdf', $data)
            ->setPaper('a4', 'landscape')
            ->download($filename);
    }

    public function exportExcel(Request $request)
    {
        $data = $this->reportData($request);
        $filename = $this->filename($data['report']['period'], 'xlsx');

        return Excel::download(new SystemUsageMetricsExport($data['report']), $filename);
    }

    public function exportPowerPoint(Request $request)
    {
        $data = $this->reportData($request);
        $filename = $this->filename($data['report']['period'], 'pptx');
        $path = $this->powerPoint->createFile($data['report']);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ])->deleteFileAfterSend(true);
    }

    /** @return array{report: array<string, mixed>, filters: array<string, string>, defaultPeriod: array{from: string, to: string}} */
    private function reportData(Request $request): array
    {
        abort_unless($request->user()?->can('feature.solicitudes-cambio.manage'), 403);

        $defaultPeriod = $this->metrics->availablePeriod();
        $validated = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $fromValue = $validated['desde'] ?? $defaultPeriod['from'];
        $toValue = $validated['hasta'] ?? $defaultPeriod['to'];
        $from = CarbonImmutable::parse($fromValue, 'America/La_Paz')->startOfDay();
        $to = CarbonImmutable::parse($toValue, 'America/La_Paz')->startOfDay();

        if ($to->lt($from)) {
            throw ValidationException::withMessages([
                'hasta' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            ]);
        }

        return [
            'report' => $this->metrics->build($from, $to),
            'filters' => [
                'desde' => $from->toDateString(),
                'hasta' => $to->toDateString(),
            ],
            'defaultPeriod' => $defaultPeriod,
        ];
    }

    /** @param array{from: string, to: string} $period */
    private function filename(array $period, string $extension): string
    {
        return sprintf(
            'metricas-uso-bolipost-%s-a-%s.%s',
            str_replace('-', '', $period['from']),
            str_replace('-', '', $period['to']),
            $extension,
        );
    }
}
