<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $report['title'] }} · Nivel nacional</title></head>
<body style="margin:0;background:#eef4fa;color:#082e60;font-family:Arial,sans-serif">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">
        <tr>
            <td align="center" style="padding:12px 4px">
                <img src="{{ $message->embedData($infographic, $report['filename'], 'image/png') }}"
                    width="860" alt="{{ $report['title'] }}. Total nacional de {{ $report['metric'] }}: {{ \App\Support\BolivianNumber::format($report['total']) }}."
                    style="display:block;width:100%;max-width:860px;height:auto;border:0;background:#f5fafe">
                <p style="margin:10px 0 0;font-size:12px;color:#526b83">Límites municipales agrupados por departamento ·
                    <a href="https://lab-tecnosocial.github.io/municipios-bolivia-2024/" style="color:#164978">Lab TecnoSocial, CPV 2024</a> ·
                    <a href="https://creativecommons.org/licenses/by/4.0/" style="color:#164978">CC BY 4.0</a>
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
