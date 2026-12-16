<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Enums;

enum TipoProducto: string
{
    case Simple = 'simple';
    case Combo = 'combo';
    case Especial = 'especial';
}
