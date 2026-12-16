<?php

declare(strict_types=1);

namespace App\Modules\Pos\Enums;

enum TipoCajaMovimiento: string
{
    case Entrada = 'entrada';
    case Retiro = 'retiro';
}
