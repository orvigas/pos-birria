<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Enums;

enum EstadoAuditLog: string
{
    case Info = 'info';
    case Ok = 'ok';
    case Error = 'error';
    case Denegado = 'denegado';
}
