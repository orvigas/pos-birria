REPORTE FINANCIERO — BIRRIERÍA EL MUÑECO POS
============================================
Periodo: {{ $desde }} a {{ $hasta }}
Solicitado por: {{ $destinatarioNombre }}
Adjuntos CSV: {{ implode(', ', $tipos) }}

RESUMEN P&L
- Órdenes cobradas: {{ $pnl['ordenes_cobradas'] }}
- Ticket promedio:  ${{ $pnl['ticket_promedio_mxn'] }} MXN
- Ventas totales:   ${{ $pnl['ventas_totales_mxn'] }} MXN
- Costo insumos:    ${{ $pnl['costo_insumos_mxn'] }} MXN
- Utilidad bruta:   ${{ $pnl['utilidad_bruta_mxn'] }} MXN
- Mermas:           ${{ $pnl['mermas_mxn'] }} MXN
- Gastos fijos:     ${{ $pnl['gastos_fijos_mxn'] }} MXN
- Gastos variables: ${{ $pnl['gastos_variables_mxn'] }} MXN
- Gastos totales:   ${{ $pnl['gastos_totales_mxn'] }} MXN
- Utilidad neta:    ${{ $pnl['utilidad_neta_mxn'] }} MXN ({{ $pnl['margen_neto_porcentaje'] }}%)

Los archivos CSV adjuntos incluyen BOM UTF-8 listos para abrirse en Excel.
