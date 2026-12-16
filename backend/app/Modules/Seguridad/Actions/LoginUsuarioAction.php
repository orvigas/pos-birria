<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

final readonly class LoginUsuarioAction
{
    public function __construct(
        private AuditContextResolver $contextResolver,
    ) {}

    /** @return array{token: string, usuario: Usuario, terminal: Terminal} */
    public function execute(string $email, string $password, string $terminalCodigo): array
    {
        $ctx = $this->contextResolver->resolve();

        $usuario = Usuario::query()
            ->with(['roles.permissions', 'permissions'])
            ->where('email', mb_strtolower(trim($email)))
            ->first();

        if (! $usuario instanceof Usuario || ! Hash::check($password, $usuario->getAuthPassword())) {
            $this->auditar($ctx, $usuario?->id, null, EstadoAuditLog::Denegado, 'credenciales_invalidas', [
                'email' => $email,
                'terminal_codigo' => $terminalCodigo,
            ]);

            throw new UnauthorizedHttpException('Bearer', 'Credenciales inválidas.');
        }

        if (! $usuario->activo) {
            $this->auditar($ctx, $usuario->id, null, EstadoAuditLog::Denegado, 'usuario_inactivo', [
                'terminal_codigo' => $terminalCodigo,
            ]);

            throw new AccessDeniedHttpException('El usuario se encuentra inactivo.');
        }

        $terminal = Terminal::query()->where('codigo', trim($terminalCodigo))->first();
        if (! $terminal instanceof Terminal || ! $terminal->activa) {
            $this->auditar($ctx, $usuario->id, $terminal?->id, EstadoAuditLog::Denegado, 'terminal_inactiva', [
                'terminal_codigo' => $terminalCodigo,
            ]);

            throw new AccessDeniedHttpException('La terminal no existe o está inactiva.');
        }

        $token = $usuario->createToken($terminal->codigo, ['pos:operar'])->plainTextToken;

        $this->auditar($ctx, $usuario->id, $terminal->id, EstadoAuditLog::Ok, 'autenticado', [
            'terminal_codigo' => $terminal->codigo,
        ]);

        return [
            'token' => $token,
            'usuario' => $usuario,
            'terminal' => $terminal,
        ];
    }

    /**
     * @param  array{correlation_id: string, usuario_id: ?int, rol_snapshot: ?string, terminal_id: ?int, ip_address: ?string, user_agent: ?string}  $ctx
     * @param  array<string, mixed>  $payload
     */
    private function auditar(array $ctx, ?int $usuarioId, ?int $terminalId, EstadoAuditLog $estado, string $paso, array $payload): void
    {
        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuarioId,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $terminalId ?? $ctx['terminal_id'],
            'modulo' => 'seguridad',
            'accion' => 'login',
            'paso' => $paso,
            'estado' => $estado,
            'payload' => $payload,
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);
    }
}
