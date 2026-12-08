<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Operación regional</title>
    <style>
        @page { margin: 30pt 36pt; }
        body { font-family: 'DejaVu Sans', sans-serif; color: #182e40; font-size: 9pt; }
        h1 { margin: 0 0 4pt; font-size: 20pt; }
        .period { color: #465c6e; margin: 0 0 14pt; }
        .card { margin: 0 0 12pt; }
        .card-header { page-break-after: avoid; }
        .card-title { margin: 0 0 4pt; font-size: 11pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #dce4ec; padding: 4pt 6pt; text-align: left; }
        thead { background: #173655; color: #fff; }
        tbody tr:nth-child(even) { background: #f5f8fb; }
        tfoot { display: table-row-group; background: #eaf0f5; }
        tr { page-break-inside: avoid; }
        .text-right { text-align: right; }
        .font-weight-bold { font-weight: bold; }
        .text-muted { color: #465c6e; }
        .report-notes { font-size: 8pt; margin: 0; padding-left: 13pt; page-break-inside: avoid; }
    </style>
</head>
<body>
    <h1>Operación regional</h1>
    <p class="period">{{ $departmentLabel }} · {{ $periodLabel }}</p>

    @include('reportes.partials.operacion-regional-tables')
</body>
</html>
