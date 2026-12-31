<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Pos\Models\TurnoCaja;
use App\Support\Exceptions\DomainProblemException;

final readonly class VerificarSaldoRetiroAction
{
    public function __construct(private CalcularResumenTurnoAction $calcularResumen) {}

    /**
     * Todo retiro de la gaveta cabe en el efectivo esperado.
     * El turno debe venir bloqueado (FOR UPDATE), para que dos retiros simultáneos no gasten el mismo saldo.
     *
     * @param  numeric-string  $montoMxn
     */
    public function execute(TurnoCaja $turnoBloqueado, string $montoMxn): void
    {
        /** @var numeric-string $esperado */
        $esperado = $this->calcularResumen->execute($turnoBloqueado)['efectivo_esperado_mxn'];

        if (bccomp($montoMxn, $esperado, 2) > 0) {
            throw new DomainProblemException(422, 'SALDO_INSUFICIENTE', "El retiro supera el efectivo esperado en caja (\${$esperado}). Las propinas en efectivo no cuentan para este saldo.");
        }
    }
}
