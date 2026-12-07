Correos de Bolivia · SIOP
{{ $report['title'] }} · Nivel nacional

Corte del sistema {{ $report['generatedAt']->format('d/m/Y H:i') }} (hora de Bolivia)
{{ $report['description'] }}

@foreach ($report['departments'] as $department)
{!! $department['label'] !!} — {{ \App\Support\BolivianNumber::format($department['total']) }} — {!! $department['detail'] !!}{{ "\n" }}
@endforeach

Total nacional de {{ $report['metric'] }}: {{ \App\Support\BolivianNumber::format($report['total']) }}.
{{ $report['message'] }}
