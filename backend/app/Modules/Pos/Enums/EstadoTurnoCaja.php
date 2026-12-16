<?php

declare(strict_types=1);

namespace App\Modules\Pos\Enums;

enum EstadoTurnoCaja: string
{
    case Abierto = 'abierto';
    case Cerrado = 'cerrado';
    case Bloqueado = 'bloqueado';
}
