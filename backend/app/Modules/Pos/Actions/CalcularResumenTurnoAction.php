<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Pos\Models\TurnoCaja;

final readonly class CalcularResumenTurnoAction
{
    /**
     * Calcula el resumen exacto del turno usando aritmética decimal bcmath (cero float).
     *
     * @return array{
     *     fondo_inicial_mxn: string,
     *     total_entradas_mxn: string,
     *     total_retiros_mxn: string,
     *     efectivo_esperado_mxn: string,
     *     efectivo_contado_cierre_mxn: ?string,
     *     diferencia_mxn: ?string
     * }
     */
    public function execute(TurnoCaja $turno): array
    {
        $turno->loadMissing('movimientos');

        /** @var numeric-string $fondo */
        $fondo = (string) $turno->fondo_inicial_mxn;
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

        $esperado = bcsub(bcadd($fondo, $entradas, 2), $retiros, 2);
        $contado = $turno->efectivo_contado_cierre_mxn !== null
            ? (string) $turno->efectivo_contado_cierre_mxn
            : null;

        /** @var ?numeric-string $contadoNumeric */
        $contadoNumeric = $contado;
        $diferencia = $contadoNumeric !== null
            ? bcsub($contadoNumeric, $esperado, 2)
            : null;

        return [
            'fondo_inicial_mxn' => $fondo,
            'total_entradas_mxn' => $entradas,
            'total_retiros_mxn' => $retiros,
            'efectivo_esperado_mxn' => $esperado,
            'efectivo_contado_cierre_mxn' => $contado,
            'diferencia_mxn' => $diferencia,
        ];
    }
}
