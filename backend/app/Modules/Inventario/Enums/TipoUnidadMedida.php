<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Enums;

enum TipoUnidadMedida: string
{
    case Masa = 'masa';
    case Volumen = 'volumen';
    case Pieza = 'pieza';
}
