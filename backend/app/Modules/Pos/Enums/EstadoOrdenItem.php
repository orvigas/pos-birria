<?php

declare(strict_types=1);

namespace App\Modules\Pos\Enums;

enum EstadoOrdenItem: string
{
    case Activo = 'activo';
    case Cancelado = 'cancelado';
}
