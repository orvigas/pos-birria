<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\RateLimiter;

final readonly class VerificarPinAutorizacionAction
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function __construct(
        private AuditContextResolver $contextResolver,
    ) {}

    public function execute(Usuario $solicitante, string $pin, ?string $motivo = null): Usuario
    {
        $ctx = $this->contextResolver->resolve();
        $rateKey = 'verificar-pin:'.$solicitante->id;

        if (RateLimiter::tooManyAttempts($rateKey, self::MAX_ATTEMPTS)) {
            $retryAfter = RateLimiter::availableIn($rateKey);
            $this->auditar($ctx, $solicitante->id, EstadoAuditLog::Denegado, 'rate_limit_excedido', $motivo, [
                'retry_after' => $retryAfter,
            ]);

            throw new DomainProblemException(
                status: 429,
                errorCode: 'PIN_RATE_LIMIT',
                detail: 'Demasiados intentos de PIN. Intenta de nuevo en un minuto.',
                headers: ['Retry-After' => (string) $retryAfter],
            );
        }

        // Solo usuarios activos con rol administrador o gerente y pin_hash configurado
        $supervisores = Usuario::query()
            ->activos()
            ->whereNotNull('pin_hash')
            ->role(['administrador', 'gerente'], 'sanctum')
            ->with('roles')
            ->get();

        foreach ($supervisores as $supervisor) {
            if ($supervisor->verificarPin($pin)) {
                RateLimiter::clear($rateKey);

                $this->auditar($ctx, $solicitante->id, EstadoAuditLog::Ok, 'pin_valido', $motivo, [
                    'autorizado_por_id' => $supervisor->id,
                ]);

                return $supervisor;
            }
        }

        RateLimiter::hit($rateKey, self::DECAY_SECONDS);

        $this->auditar($ctx, $solicitante->id, EstadoAuditLog::Denegado, 'pin_invalido', $motivo, []);

        throw new DomainProblemException(403, 'PIN_INVALIDO', 'PIN de autorización inválido.');
    }

    /**
     * @param  array{correlation_id: string, usuario_id: ?int, rol_snapshot: ?string, terminal_id: ?int, ip_address: ?string, user_agent: ?string}  $ctx
     * @param  array<string, mixed>  $payload
     */
    private function auditar(array $ctx, int $solicitanteId, EstadoAuditLog $estado, string $paso, ?string $motivo, array $payload): void
    {
        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $solicitanteId,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => 'seguridad',
            'accion' => 'verificar_pin',
            'paso' => $paso,
            'estado' => $estado,
            'payload' => $payload,
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
            'motivo' => $motivo,
        ]);
    }
}
