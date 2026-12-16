<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\TurnoCaja;

final readonly class ObtenerTurnoActivoAction
{
    public function execute(int $terminalId): ?TurnoCaja
    {
        return TurnoCaja::query()
            ->with(['terminal', 'horario', 'usuarioApertura', 'usuarioCierre', 'movimientos'])
            ->where('terminal_id', $terminalId)
            ->whereIn('estado', [EstadoTurnoCaja::Abierto->value, EstadoTurnoCaja::Bloqueado->value])
            ->first();
    }
}
