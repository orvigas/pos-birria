<?php

declare(strict_types=1);

namespace App\Modules\Configuracion\Enums;

enum TipoParametro: string
{
    case String = 'string';
    case Text = 'text';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Boolean = 'boolean';
    case Email = 'email';
    case Phone = 'phone';
    case Url = 'url';
    case Json = 'json';
}
