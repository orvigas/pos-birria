<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Enums;

enum TipoOperacionOrigenPos: string
{
    case Venta = 'venta';
    case ReversoCancelacion = 'reverso_cancelacion';
}
