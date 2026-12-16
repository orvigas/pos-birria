<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Support;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class AuditContextResolver
{
    /**
     * @return array{
     *     correlation_id: string,
     *     usuario_id: ?int,
     *     rol_snapshot: ?string,
     *     terminal_id: ?int,
     *     ip_address: ?string,
     *     user_agent: ?string
     * }
     */
    public function resolve(): array
    {
        $correlationId = Context::get('correlation_id');
        if (! is_string($correlationId) || $correlationId === '') {
            $correlationId = (string) Str::uuid();
        }

        $usuarioId = $this->resolveUsuarioId();
        $rolSnapshot = $this->resolveRolSnapshot($usuarioId);

        $terminalId = Context::get('terminal_id');
        $ipAddress = Context::get('ip_address');
        $userAgent = Context::get('user_agent');

        return [
            'correlation_id' => $correlationId,
            'usuario_id' => $usuarioId,
            'rol_snapshot' => $rolSnapshot,
            'terminal_id' => is_numeric($terminalId) ? (int) $terminalId : null,
            'ip_address' => is_string($ipAddress) && $ipAddress !== '' ? $ipAddress : null,
            'user_agent' => is_string($userAgent) && $userAgent !== '' ? $userAgent : null,
        ];
    }

    public function resolveUsuarioId(): ?int
    {
        $ctxUserId = Context::get('usuario_id');
        if (is_numeric($ctxUserId)) {
            return (int) $ctxUserId;
        }

        $sanctumId = Auth::guard('sanctum')->id();
        if (is_numeric($sanctumId)) {
            return (int) $sanctumId;
        }

        $defaultId = Auth::id();

        return is_numeric($defaultId) ? (int) $defaultId : null;
    }

    private function resolveRolSnapshot(?int $usuarioId): ?string
    {
        $ctxRol = Context::get('rol_snapshot');
        if (is_string($ctxRol) && $ctxRol !== '') {
            return $ctxRol;
        }

        if ($usuarioId === null) {
            return null;
        }

        // Consulta directa para evitar LazyLoadingViolationException bajo Model::shouldBeStrict()
        $roles = DB::table('seguridad.model_has_roles as mhr')
            ->join('seguridad.roles as r', 'r.id', '=', 'mhr.role_id')
            ->where('mhr.model_type', Usuario::class)
            ->where('mhr.model_id', $usuarioId)
            ->orderBy('r.name')
            ->pluck('r.name')
            ->all();

        if ($roles === []) {
            return null;
        }

        return implode(',', $roles);
    }
}
