<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Seguridad\Models\PersonalAccessToken;
use App\Modules\Seguridad\Models\Usuario;

final readonly class LogoutUsuarioAction
{
    public function __construct(
        private AuditContextResolver $contextResolver,
    ) {}

    public function execute(Usuario $usuario): void
    {
        $ctx = $this->contextResolver->resolve();
        $token = $usuario->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuario->id,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => 'seguridad',
            'accion' => 'logout',
            'paso' => 'token_revocado',
            'estado' => EstadoAuditLog::Ok,
            'payload' => [],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);
    }
}
