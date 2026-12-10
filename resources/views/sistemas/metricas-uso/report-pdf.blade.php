<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Métricas de uso Bolipost</title>
    <style>
        @page { size: A4 landscape; margin: 18px 22px; }
        body { font-family: DejaVu Sans, sans-serif; color: #263746; font-size: 9px; }
        h1 { color: #173655; font-size: 20px; margin: 0 0 4px; }
        h2 { color: #173655; font-size: 13px; margin: 16px 0 7px; }
        p { margin: 3px 0 8px; }
        .muted { color: #65717e; }
        .topline { border-top: 4px solid #e31e24; margin-bottom: 12px; }
        .period { font-size: 10px; margin: 0 0 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 11px; }
        th { background: #173655; color: #fff; font-weight: bold; text-align: left; }
        th, td { border: 1px solid #d9e0e7; padding: 5px 6px; vertical-align: top; }
        .kpis td { width: 20%; background: #f5f8fb; }
        .kpi-number { color: #173655; font-size: 16px; font-weight: bold; }
        .section { page-break-inside: avoid; }
        .page-break { page-break-before: always; }
        .right { text-align: right; }
        .note { background: #f5f8fb; border-left: 3px solid #e31e24; padding: 7px 9px; margin-top: 6px; }
        .two-col td { width: 50%; }
    </style>
</head>
<body>
    @php($fmt = fn ($value) => number_format((int) $value, 0, ',', '.'))
    <div class="topline"></div>
    <h1>Métricas de uso del sistema Bolipost</h1>
    <p class="period muted">Periodo: {{ $report['period']['label'] }} · Fuente: auditoría del sistema.</p>

    <table class="kpis">
        <tr>
            <td><div class="kpi-number">{{ $fmt($report['totals']['screen_entries']) }}</div><strong>Entradas a pantallas</strong><br><span class="muted">{{ $fmt($report['totals']['active_accounts']) }} cuentas activas</span></td>
            <td><div class="kpi-number">{{ $fmt($report['highlights']['module']['entries']) }}</div><strong>Área más activa</strong><br>{{ $report['highlights']['module']['label'] }}</td>
            <td><div class="kpi-number">{{ $fmt($report['highlights']['screen']['entries']) }}</div><strong>Pantalla más visitada</strong><br>{{ $report['highlights']['screen']['label'] }}</td>
            <td><div class="kpi-number">{{ $fmt($report['highlights']['function']['invocations']) }}</div><strong>Función más utilizada</strong><br>{{ $report['highlights']['function']['label'] }}</td>
            <td><div class="kpi-number">{{ $fmt($report['highlights']['department']['entries']) }}</div><strong>Departamento líder*</strong><br>{{ $report['highlights']['department']['label'] }}</td>
        </tr>
    </table>
    <div class="note"><strong>Cuenta con más entradas:</strong> {{ $report['highlights']['user']['name'] }} ({{ $fmt($report['highlights']['user']['entries']) }} entradas; regional {{ $report['highlights']['user']['regional'] }}). *El ranking departamental considera solo cuentas sin empresa asociada.</div>

    <div class="section">
        <h2>Actividad por mes</h2>
        <table><thead><tr><th>Mes</th><th class="right">Entradas a pantallas</th></tr></thead><tbody>
            @forelse ($report['monthly'] as $row)
                <tr><td>{{ $row['label'] }}</td><td class="right">{{ $fmt($row['entries']) }}</td></tr>
            @empty
                <tr><td colspan="2">Sin registros para este periodo.</td></tr>
            @endforelse
        </tbody></table>
    </div>

    <div class="section">
        <h2>Uso por área</h2>
        <table><thead><tr><th>Área o módulo</th><th class="right">Entradas</th><th class="right">Porcentaje</th></tr></thead><tbody>
            @foreach ($report['modules'] as $row)
                <tr><td>{{ $row['label'] }}</td><td class="right">{{ $fmt($row['entries']) }}</td><td class="right">{{ number_format($row['share'], 1, ',', '.') }}%</td></tr>
            @endforeach
        </tbody></table>
    </div>

    <div class="page-break"></div>
    <div class="topline"></div>
    <h1>Rankings de uso</h1>
    <p class="period muted">Periodo: {{ $report['period']['label'] }}</p>

    <table class="two-col"><tr>
        <td>
            <h2>Departamentos · cuentas sin empresa</h2>
            <table><thead><tr><th>Departamento</th><th class="right">Entradas</th><th class="right">Cuentas</th></tr></thead><tbody>
                @forelse ($report['departments'] as $row)
                    <tr><td>{{ $row['label'] }}</td><td class="right">{{ $fmt($row['entries']) }}</td><td class="right">{{ $fmt($row['active_accounts']) }}</td></tr>
                @empty
                    <tr><td colspan="3">Sin cuentas con empresa vacía.</td></tr>
                @endforelse
                @if ($report['department_scope']['unassigned_entries'] > 0)
                    <tr><td>Sin departamento asignado</td><td class="right">{{ $fmt($report['department_scope']['unassigned_entries']) }}</td><td class="right">{{ $fmt($report['department_scope']['unassigned_accounts']) }}</td></tr>
                @endif
            </tbody></table>
            <p class="muted">{{ $fmt($report['department_scope']['unassigned_entries']) }} entradas de {{ $fmt($report['department_scope']['unassigned_accounts']) }} cuentas sin Regional reconocida no se asignan a un departamento.</p>
        </td>
        <td>
            <h2>Cuentas con más entradas</h2>
            <table><thead><tr><th>Puesto</th><th>Cuenta</th><th>Regional</th><th class="right">Entradas</th></tr></thead><tbody>
                @foreach ($report['users'] as $index => $row)
                    <tr><td>{{ $row['rank'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['regional'] }}</td><td class="right">{{ $fmt($row['entries']) }}</td></tr>
                @endforeach
            </tbody></table>
            <p class="muted">Incluye cuentas con y sin empresa. Cada cuenta puede generar muchas entradas.</p>
        </td>
    </tr></table>

    <table class="two-col"><tr>
        <td>
            <h2>Pantallas más visitadas</h2>
            <table><thead><tr><th>Puesto</th><th>Pantalla</th><th class="right">Entradas</th></tr></thead><tbody>
                @foreach (collect($report['screens'])->take(10) as $index => $row)
                    <tr><td>{{ $index + 1 }}</td><td>{{ $row['label'] }}</td><td class="right">{{ $fmt($row['entries']) }}</td></tr>
                @endforeach
            </tbody></table>
        </td>
        <td>
            <h2>Funciones más utilizadas</h2>
            <table><thead><tr><th>Puesto</th><th>Función</th><th class="right">Invocaciones</th></tr></thead><tbody>
                @foreach (collect($report['functions'])->take(10) as $index => $row)
                    <tr><td>{{ $index + 1 }}</td><td>{{ $row['label'] }}</td><td class="right">{{ $fmt($row['invocations']) }}</td></tr>
                @endforeach
            </tbody></table>
        </td>
    </tr></table>

    <div class="note"><strong>Cómo leerlo:</strong> una entrada es una pantalla abierta registrada como ENTRO. No equivale a una persona única ni a un clic exacto. Las búsquedas registradas no diferencian entre botón y tecla Enter.</div>
</body>
</html>
