<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Alerta de Fallo Crítico — Birriería El Muñeco POS</title>
</head>
<body style="margin:0;padding:24px;background-color:#1c1917;color:#f5f5f4;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:680px;margin:0 auto;background-color:#292524;border:1px solid #991b1b;border-radius:12px;overflow:hidden;">
    <tr>
        <td style="background-color:#7f1d1d;padding:18px 24px;">
            <p style="margin:0;font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#fecaca;font-weight:700;">
                Alerta de Fallo Crítico · {{ strtoupper($payload->entorno) }}
            </p>
            <h1 style="margin:6px 0 0;font-size:20px;color:#ffffff;">
                {{ class_basename($payload->clase) }} ({{ $payload->origen }})
            </h1>
        </td>
    </tr>
    <tr>
        <td style="padding:20px 24px;">
            <p style="margin:0 0 16px;font-size:14px;line-height:1.5;color:#fde68a;background-color:#1c1917;padding:12px 14px;border-radius:8px;border-left:4px solid #ef4444;">
                {{ $payload->mensaje }}
            </p>

            <table role="presentation" width="100%" cellspacing="0" cellpadding="6" style="font-size:13px;border-collapse:collapse;">
                <tr>
                    <td style="color:#a8a29e;width:160px;border-bottom:1px solid #44403c;">Fecha y hora</td>
                    <td style="color:#f5f5f4;border-bottom:1px solid #44403c;">{{ $payload->ocurridoEn }}</td>
                </tr>
                <tr>
                    <td style="color:#a8a29e;border-bottom:1px solid #44403c;">Origen</td>
                    <td style="color:#f5f5f4;border-bottom:1px solid #44403c;">{{ $payload->origen }}</td>
                </tr>
                <tr>
                    <td style="color:#a8a29e;border-bottom:1px solid #44403c;">Correlation ID</td>
                    <td style="color:#f5f5f4;font-family:monospace;border-bottom:1px solid #44403c;">{{ $payload->correlationId }}</td>
                </tr>
                <tr>
                    <td style="color:#a8a29e;border-bottom:1px solid #44403c;">Ruta / Job</td>
                    <td style="color:#f5f5f4;border-bottom:1px solid #44403c;">{{ $payload->rutaOMetodo ?? 'N/A' }}</td>
                </tr>
                <tr>
                    <td style="color:#a8a29e;border-bottom:1px solid #44403c;">Ubicación</td>
                    <td style="color:#f5f5f4;font-family:monospace;border-bottom:1px solid #44403c;">{{ $payload->archivo }}:{{ $payload->linea }}</td>
                </tr>
                <tr>
                    <td style="color:#a8a29e;border-bottom:1px solid #44403c;">Usuario</td>
                    <td style="color:#f5f5f4;border-bottom:1px solid #44403c;">{{ $payload->usuarioResumen ?? 'No autenticado / Sistema' }}</td>
                </tr>
                <tr>
                    <td style="color:#a8a29e;border-bottom:1px solid #44403c;">Clase</td>
                    <td style="color:#f5f5f4;font-family:monospace;border-bottom:1px solid #44403c;">{{ $payload->clase }}</td>
                </tr>
            </table>

            @if ($payload->contextoSeguro !== [])
                <h2 style="margin:20px 0 8px;font-size:13px;text-transform:uppercase;color:#d6d3d1;">Contexto</h2>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="4" style="font-size:12px;background-color:#1c1917;border-radius:8px;">
                    @foreach ($payload->contextoSeguro as $k => $v)
                        <tr>
                            <td style="color:#a8a29e;width:150px;padding:6px 10px;">{{ $k }}</td>
                            <td style="color:#e7e5e4;font-family:monospace;padding:6px 10px;">{{ is_bool($v) ? ($v ? 'true' : 'false') : (string) ($v ?? 'null') }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @if ($payload->stackFrames !== [])
                <h2 style="margin:20px 0 8px;font-size:13px;text-transform:uppercase;color:#d6d3d1;">Stack trace (top {{ count($payload->stackFrames) }})</h2>
                <pre style="margin:0;padding:12px;background-color:#0c0a09;color:#d6d3d1;border-radius:8px;font-size:11px;line-height:1.45;overflow-x:auto;white-space:pre-wrap;">@foreach ($payload->stackFrames as $frame){{ $frame }}
@endforeach</pre>
            @endif

            <p style="margin:20px 0 0;font-size:11px;color:#78716c;">
                Huella de deduplicación: {{ substr($payload->huella, 0, 16) }} · Birriería El Muñeco POS.
            </p>
        </td>
    </tr>
</table>
</body>
</html>
