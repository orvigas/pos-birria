<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class GenerarResumenFinancieroAction
{
    /**
     * @return array<string, mixed>
     */
    public function execute(string $desde, string $hasta): array
    {
        $inicio = CarbonImmutable::createFromFormat('!Y-m-d', $desde, 'America/Mexico_City')
            ->startOfDay()
            ->format('Y-m-d H:i:sP');
        $fin = CarbonImmutable::createFromFormat('!Y-m-d', $hasta, 'America/Mexico_City')
            ->endOfDay()
            ->format('Y-m-d H:i:sP');

        // 1. Ventas cobradas
        $ventasRow = DB::table('pos.ordenes as o')
            ->join('pos.estados_orden as eo', 'eo.id', '=', 'o.estado_id')
            ->where('eo.codigo', 'COBRADA')
            ->whereBetween('o.cobrado_en', [$inicio, $fin])
            ->selectRaw('COUNT(*)::int as ordenes_cobradas, COALESCE(SUM(o.subtotal_mxn), 0) as total_bruto, COALESCE(SUM(o.descuento_mxn), 0) as total_descuentos, COALESCE(SUM(o.total_mxn), 0) as total_ventas')
            ->first();

        $ordenesCobradas = (int) ($ventasRow->ordenes_cobradas ?? 0);
        /** @var numeric-string $ventasBrutas */
        $ventasBrutas = bcadd((string) ($ventasRow->total_bruto ?? '0'), '0', 2);
        /** @var numeric-string $descuentosMxn */
        $descuentosMxn = bcadd((string) ($ventasRow->total_descuentos ?? '0'), '0', 2);
        /** @var numeric-string $ventasTotales */
        $ventasTotales = bcadd((string) ($ventasRow->total_ventas ?? '0'), '0', 2);
        $ticketPromedio = $ordenesCobradas > 0
            ? bcdiv($ventasTotales, (string) $ordenesCobradas, 2)
            : '0.00';

        // 2. Costo de insumos vendidos (salida_venta_pos negativa - reverso_cancelacion_pos positiva)
        $costoRow = DB::table('inventario.movimientos')
            ->whereIn('tipo', ['salida_venta_pos', 'reverso_cancelacion_pos'])
            ->whereBetween('creado_en', [$inicio, $fin])
            ->selectRaw('COALESCE(SUM((-cantidad) * costo_unitario_mxn), 0) as costo_insumos')
            ->first();

        /** @var numeric-string $costoInsumos */
        $costoInsumos = bcadd((string) ($costoRow->costo_insumos ?? '0'), '0', 2);

        // 3. Mermas
        $mermasTotalRaw = DB::table('finanzas.mermas')
            ->whereBetween('creado_en', [$inicio, $fin])
            ->sum('costo_total_mxn');
        /** @var numeric-string $mermasTotal */
        $mermasTotal = bcadd((string) $mermasTotalRaw, '0', 2);

        // 4. Gastos fijos vs variables (no eliminados)
        $gastosPorTipo = DB::table('finanzas.gastos as g')
            ->join('finanzas.gasto_tipos as gt', 'gt.id', '=', 'g.tipo_gasto_id')
            ->whereNull('g.eliminado_en')
            ->whereBetween('g.fecha', [$desde, $hasta])
            ->groupBy('gt.nombre')
            ->selectRaw('gt.nombre as tipo, COALESCE(SUM(g.monto_mxn), 0) as total')
            ->get();

        /** @var numeric-string $gastosFijos */
        $gastosFijos = '0.00';
        /** @var numeric-string $gastosVariables */
        $gastosVariables = '0.00';

        foreach ($gastosPorTipo as $row) {
            /** @var numeric-string $monto */
            $monto = bcadd((string) $row->total, '0', 2);
            if (mb_strtolower((string) $row->tipo) === 'fijo') {
                $gastosFijos = bcadd($gastosFijos, $monto, 2);
            } else {
                $gastosVariables = bcadd($gastosVariables, $monto, 2);
            }
        }

        $gastosTotales = bcadd($gastosFijos, $gastosVariables, 2);
        $utilidadBruta = bcsub($ventasTotales, $costoInsumos, 2);
        $utilidadNeta = bcsub(bcsub($utilidadBruta, $mermasTotal, 2), $gastosTotales, 2);
        $margenNetoPct = bccomp($ventasTotales, '0.00', 2) > 0
            ? bcmul(bcdiv($utilidadNeta, $ventasTotales, 4), '100', 2)
            : '0.00';

        // 5. Desglose por canal de venta
        $porCanal = DB::table('pos.ordenes as o')
            ->join('pos.estados_orden as eo', 'eo.id', '=', 'o.estado_id')
            ->join('pos.canales_venta as cv', 'cv.id', '=', 'o.canal_venta_id')
            ->where('eo.codigo', 'COBRADA')
            ->whereBetween('o.cobrado_en', [$inicio, $fin])
            ->groupBy('cv.codigo', 'cv.nombre')
            ->orderByDesc(DB::raw('SUM(o.total_mxn)'))
            ->selectRaw('cv.codigo, cv.nombre, COUNT(*)::int as ordenes, COALESCE(SUM(o.total_mxn), 0) as total_mxn')
            ->get()
            ->map(static fn ($r): array => [
                'codigo' => (string) $r->codigo,
                'nombre' => (string) $r->nombre,
                'ordenes' => (int) $r->ordenes,
                'total_mxn' => bcadd((string) $r->total_mxn, '0', 2),
            ])
            ->values()
            ->all();

        // 6. Desglose por método de pago
        $porMetodoPago = DB::table('pos.orden_pagos as p')
            ->join('pos.ordenes as o', 'o.id', '=', 'p.orden_id')
            ->join('pos.estados_orden as eo', 'eo.id', '=', 'o.estado_id')
            ->join('pos.metodos_pago as mp', 'mp.id', '=', 'p.metodo_pago_id')
            ->where('eo.codigo', 'COBRADA')
            ->whereBetween('o.cobrado_en', [$inicio, $fin])
            ->groupBy('mp.codigo', 'mp.nombre')
            ->orderByDesc(DB::raw('SUM(p.monto_mxn)'))
            ->selectRaw('mp.codigo, mp.nombre, COUNT(*)::int as pagos, COALESCE(SUM(p.monto_mxn), 0) as total_mxn')
            ->get()
            ->map(static fn ($r): array => [
                'codigo' => (string) $r->codigo,
                'nombre' => (string) $r->nombre,
                'pagos' => (int) $r->pagos,
                'total_mxn' => bcadd((string) $r->total_mxn, '0', 2),
            ])
            ->values()
            ->all();

        // 7. Top 10 productos vendidos
        $topProductos = DB::table('pos.orden_items as oi')
            ->join('pos.ordenes as o', 'o.id', '=', 'oi.orden_id')
            ->join('pos.estados_orden as eo', 'eo.id', '=', 'o.estado_id')
            ->where('eo.codigo', 'COBRADA')
            ->where('oi.estado', 'activo')
            ->whereBetween('o.cobrado_en', [$inicio, $fin])
            ->groupBy('oi.producto_id', 'oi.nombre_snapshot')
            ->orderByDesc(DB::raw('SUM(oi.subtotal_mxn)'))
            ->limit(10)
            ->selectRaw('oi.producto_id, oi.nombre_snapshot as nombre, COALESCE(SUM(oi.cantidad), 0)::int as piezas, COALESCE(SUM(oi.subtotal_mxn), 0) as total_mxn')
            ->get()
            ->map(static fn ($r): array => [
                'producto_id' => (int) $r->producto_id,
                'nombre' => (string) $r->nombre,
                'piezas' => (int) $r->piezas,
                'total_mxn' => bcadd((string) $r->total_mxn, '0', 2),
            ])
            ->values()
            ->all();

        return [
            'periodo' => [
                'desde' => $desde,
                'hasta' => $hasta,
            ],
            'pnl' => [
                'ordenes_cobradas' => $ordenesCobradas,
                'ticket_promedio_mxn' => $ticketPromedio,
                'ventas_brutas_mxn' => $ventasBrutas,
                'descuentos_mxn' => $descuentosMxn,
                'ventas_totales_mxn' => $ventasTotales,
                'costo_insumos_mxn' => $costoInsumos,
                'utilidad_bruta_mxn' => $utilidadBruta,
                'mermas_mxn' => $mermasTotal,
                'gastos_fijos_mxn' => $gastosFijos,
                'gastos_variables_mxn' => $gastosVariables,
                'gastos_totales_mxn' => $gastosTotales,
                'utilidad_neta_mxn' => $utilidadNeta,
                'margen_neto_porcentaje' => $margenNetoPct,
            ],
            'por_canal' => $porCanal,
            'por_metodo_pago' => $porMetodoPago,
            'top_productos' => $topProductos,
        ];
    }
}
