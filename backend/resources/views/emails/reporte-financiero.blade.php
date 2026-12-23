<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Financiero — Birriería El Muñeco</title>
</head>
<body style="margin:0;padding:24px;background-color:#f5f5f4;color:#1c1917;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:660px;margin:0 auto;background-color:#ffffff;border:1px solid #e7e5e4;border-radius:12px;overflow:hidden;">
    <tr>
        <td style="background-color:#7c1d24;padding:20px 24px;color:#fef3c7;">
            <p style="margin:0;font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#fcd34d;font-weight:700;">
                Birriería El Muñeco POS · Finanzas
            </p>
            <h1 style="margin:6px 0 0;font-size:20px;color:#ffffff;">
                Reporte Financiero ({{ $desde }} a {{ $hasta }})
            </h1>
        </td>
    </tr>
    <tr>
        <td style="padding:22px 24px;">
            <p style="margin:0 0 16px;font-size:14px;color:#44403c;">
                Hola <strong>{{ $destinatarioNombre }}</strong>, aquí tienes el resumen P&amp;L del periodo solicitado junto con los archivos CSV adjuntos ({{ implode(', ', $tipos) }}).
            </p>

            <table role="presentation" width="100%" cellspacing="0" cellpadding="8" style="border-collapse:collapse;font-size:13px;border:1px solid #e7e5e4;">
                <thead>
                    <tr style="background-color:#fafaf9;border-bottom:2px solid #d6d3d1;">
                        <th align="left" style="color:#57534e;">Concepto</th>
                        <th align="right" style="color:#57534e;">Monto / Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr style="border-bottom:1px solid #e7e5e4;">
                        <td>Órdenes cobradas</td>
                        <td align="right" style="font-weight:600;">{{ $pnl['ordenes_cobradas'] }}</td>
                    </tr>
                    <tr style="border-bottom:1px solid #e7e5e4;">
                        <td>Ticket promedio</td>
                        <td align="right">${{ $pnl['ticket_promedio_mxn'] }} MXN</td>
                    </tr>
                    <tr style="border-bottom:1px solid #e7e5e4;background-color:#f0fdf4;">
                        <td style="font-weight:700;color:#166534;">Ventas totales</td>
                        <td align="right" style="font-weight:700;color:#166534;">${{ $pnl['ventas_totales_mxn'] }} MXN</td>
                    </tr>
                    <tr style="border-bottom:1px solid #e7e5e4;">
                        <td>Costo teórico de insumos</td>
                        <td align="right">${{ $pnl['costo_insumos_mxn'] }} MXN</td>
                    </tr>
                    <tr style="border-bottom:1px solid #e7e5e4;">
                        <td>Utilidad bruta</td>
                        <td align="right" style="font-weight:600;">${{ $pnl['utilidad_bruta_mxn'] }} MXN</td>
                    </tr>
                    <tr style="border-bottom:1px solid #e7e5e4;">
                        <td>Mermas</td>
                        <td align="right">${{ $pnl['mermas_mxn'] }} MXN</td>
                    </tr>
                    <tr style="border-bottom:1px solid #e7e5e4;">
                        <td>Gastos fijos / variables</td>
                        <td align="right">${{ $pnl['gastos_fijos_mxn'] }} / ${{ $pnl['gastos_variables_mxn'] }} MXN</td>
                    </tr>
                    <tr style="border-bottom:1px solid #e7e5e4;">
                        <td>Gastos totales</td>
                        <td align="right">${{ $pnl['gastos_totales_mxn'] }} MXN</td>
                    </tr>
                    <tr style="background-color:#fefce8;">
                        <td style="font-weight:700;font-size:14px;">Utilidad neta ({{ $pnl['margen_neto_porcentaje'] }}%)</td>
                        <td align="right" style="font-weight:700;font-size:14px;">${{ $pnl['utilidad_neta_mxn'] }} MXN</td>
                    </tr>
                </tbody>
            </table>

            @if ($porCanal !== [])
                <h2 style="margin:20px 0 8px;font-size:13px;text-transform:uppercase;color:#78716c;">Ventas por canal</h2>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="6" style="border-collapse:collapse;font-size:12px;border:1px solid #e7e5e4;">
                    @foreach ($porCanal as $c)
                        <tr style="border-bottom:1px solid #e7e5e4;">
                            <td>{{ $c['nombre'] }} ({{ $c['ordenes'] }} órdenes)</td>
                            <td align="right" style="font-weight:600;">${{ $c['total_mxn'] }} MXN</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            <p style="margin:20px 0 0;font-size:11px;color:#78716c;">
                Los archivos CSV adjuntos incluyen codificación UTF-8 con BOM listos para abrirse en Excel. Este correo se envió exclusivamente al buzón registrado de tu usuario en el POS.
            </p>
        </td>
    </tr>
</table>
</body>
</html>
