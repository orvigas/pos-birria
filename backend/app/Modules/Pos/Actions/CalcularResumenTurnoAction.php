<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Pos\Models\TurnoCaja;
use Illuminate\Support\Facades\DB;

final readonly class CalcularResumenTurnoAction
{
    /**
     * Calcula el resumen exacto del turno usando aritmética decimal bcmath (cero float).
     *
     * @param  array{
     *     ventas_efectivo_mxn: numeric-string,
     *     ventas_tarjeta_mxn: numeric-string,
     *     ventas_transferencia_mxn: numeric-string,
     *     propinas_efectivo_mxn: numeric-string
     * }|null  $ventasPrecalculadas
     * @return array{
     *     fondo_inicial_mxn: string,
     *     ventas_efectivo_mxn: string,
     *     ventas_tarjeta_mxn: string,
     *     ventas_transferencia_mxn: string,
     *     propinas_efectivo_mxn: string,
     *     total_entradas_mxn: string,
     *     total_retiros_mxn: string,
     *     efectivo_esperado_mxn: string,
     *     efectivo_contado_cierre_mxn: ?string,
     *     diferencia_mxn: ?string
     * }
     */
    public function execute(TurnoCaja $turno, ?array $ventasPrecalculadas = null): array
    {
        $turno->loadMissing('movimientos');

        $ventas = $ventasPrecalculadas ?? ($this->agregarVentasPorTurnos([$turno->id])[$turno->id] ?? $this->ventasVacias());

        /** @var numeric-string $fondo */
        $fondo = bcadd((string) $turno->fondo_inicial_mxn, '0', 2);
        /** @var numeric-string $entradas */
        $entradas = '0.00';
        /** @var numeric-string $retiros */
        $retiros = '0.00';

        foreach ($turno->movimientos as $mov) {
            /** @var numeric-string $monto */
            $monto = (string) $mov->monto_mxn;
            if ($mov->tipo === TipoCajaMovimiento::Entrada) {
                $entradas = bcadd($entradas, $monto, 2);
            } else {
                $retiros = bcadd($retiros, $monto, 2);
            }
        }

        // Las propinas en efectivo se muestran por separado y NO se suman a efectivo_esperado_mxn.
        $esperado = bcsub(
            bcadd(bcadd($fondo, $ventas['ventas_efectivo_mxn'], 2), $entradas, 2),
            $retiros,
            2,
        );
        $contado = $turno->efectivo_contado_cierre_mxn !== null
            ? bcadd((string) $turno->efectivo_contado_cierre_mxn, '0', 2)
            : null;

        /** @var ?numeric-string $contadoNumeric */
        $contadoNumeric = $contado;
        $diferencia = $contadoNumeric !== null
            ? bcsub($contadoNumeric, $esperado, 2)
            : null;

        return [
            'fondo_inicial_mxn' => $fondo,
            'ventas_efectivo_mxn' => $ventas['ventas_efectivo_mxn'],
            'ventas_tarjeta_mxn' => $ventas['ventas_tarjeta_mxn'],
            'ventas_transferencia_mxn' => $ventas['ventas_transferencia_mxn'],
            'propinas_efectivo_mxn' => $ventas['propinas_efectivo_mxn'],
            'total_entradas_mxn' => $entradas,
            'total_retiros_mxn' => $retiros,
            'efectivo_esperado_mxn' => $esperado,
            'efectivo_contado_cierre_mxn' => $contado,
            'diferencia_mxn' => $diferencia,
        ];
    }

    /**
     * Calcula resúmenes en lote sin N+1 (una sola consulta agregada de orden_pagos).
     *
     * @param  iterable<int, TurnoCaja>  $turnos
     * @return array<int, array{
     *     fondo_inicial_mxn: string,
     *     ventas_efectivo_mxn: string,
     *     ventas_tarjeta_mxn: string,
     *     ventas_transferencia_mxn: string,
     *     propinas_efectivo_mxn: string,
     *     total_entradas_mxn: string,
     *     total_retiros_mxn: string,
     *     efectivo_esperado_mxn: string,
     *     efectivo_contado_cierre_mxn: ?string,
     *     diferencia_mxn: ?string
     * }>
     */
    public function executeBatch(iterable $turnos): array
    {
        $lista = [];
        $ids = [];
        foreach ($turnos as $turno) {
            $lista[] = $turno;
            $ids[] = $turno->id;
        }

        if ($ids === []) {
            return [];
        }

        $ventasPorTurno = $this->agregarVentasPorTurnos($ids);
        $resultados = [];
        foreach ($lista as $turno) {
            $resultados[$turno->id] = $this->execute($turno, $ventasPorTurno[$turno->id] ?? $this->ventasVacias());
        }

        return $resultados;
    }

    /**
     * @param  list<int>  $turnoIds
     * @return array<int, array{
     *     ventas_efectivo_mxn: numeric-string,
     *     ventas_tarjeta_mxn: numeric-string,
     *     ventas_transferencia_mxn: numeric-string,
     *     propinas_efectivo_mxn: numeric-string
     * }>
     */
    private function agregarVentasPorTurnos(array $turnoIds): array
    {
        $rows = DB::table('pos.orden_pagos as op')
            ->join('pos.ordenes as o', 'o.id', '=', 'op.orden_id')
            ->join('pos.estados_orden as eo', 'eo.id', '=', 'o.estado_id')
            ->join('pos.metodos_pago as mp', 'mp.id', '=', 'op.metodo_pago_id')
            ->whereIn('o.turno_caja_id', $turnoIds)
            ->where('eo.codigo', 'COBRADA')
            ->groupBy('o.turno_caja_id', 'mp.codigo', 'mp.es_efectivo')
            ->select([
                'o.turno_caja_id',
                'mp.codigo as metodo_codigo',
                'mp.es_efectivo',
                DB::raw('COALESCE(SUM(op.monto_mxn), 0) as total_monto'),
                DB::raw('COALESCE(SUM(op.propina_mxn), 0) as total_propina'),
            ])
            ->get();

        $porTurno = [];
        foreach ($turnoIds as $id) {
            $porTurno[$id] = $this->ventasVacias();
        }

        foreach ($rows as $row) {
            $turnoId = (int) $row->turno_caja_id;
            $esEfectivo = (bool) $row->es_efectivo;
            $codigo = strtoupper((string) $row->metodo_codigo);
            /** @var numeric-string $monto */
            $monto = bcadd((string) $row->total_monto, '0', 2);
            /** @var numeric-string $propina */
            $propina = bcadd((string) $row->total_propina, '0', 2);

            if (! isset($porTurno[$turnoId])) {
                $porTurno[$turnoId] = $this->ventasVacias();
            }

            if ($esEfectivo) {
                $porTurno[$turnoId]['ventas_efectivo_mxn'] = bcadd($porTurno[$turnoId]['ventas_efectivo_mxn'], $monto, 2);
                $porTurno[$turnoId]['propinas_efectivo_mxn'] = bcadd($porTurno[$turnoId]['propinas_efectivo_mxn'], $propina, 2);
            } elseif ($codigo === 'TARJETA') {
                $porTurno[$turnoId]['ventas_tarjeta_mxn'] = bcadd($porTurno[$turnoId]['ventas_tarjeta_mxn'], $monto, 2);
            } elseif ($codigo === 'TRANSFERENCIA') {
                $porTurno[$turnoId]['ventas_transferencia_mxn'] = bcadd($porTurno[$turnoId]['ventas_transferencia_mxn'], $monto, 2);
            }
        }

        return $porTurno;
    }

    /**
     * @return array{
     *     ventas_efectivo_mxn: numeric-string,
     *     ventas_tarjeta_mxn: numeric-string,
     *     ventas_transferencia_mxn: numeric-string,
     *     propinas_efectivo_mxn: numeric-string
     * }
     */
    private function ventasVacias(): array
    {
        return [
            'ventas_efectivo_mxn' => '0.00',
            'ventas_tarjeta_mxn' => '0.00',
            'ventas_transferencia_mxn' => '0.00',
            'propinas_efectivo_mxn' => '0.00',
        ];
    }
}
