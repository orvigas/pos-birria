<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Pos\Models\Orden;
use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

final readonly class DescartarVentaOfflineAction
{
    private const ACCION = 'descartar_venta_offline';

    public function __construct(
        private VerificarPinAutorizacionAction $verificarPin,
        private AuditContextResolver $contextResolver,
    ) {}

    /**
     * Deja constancia del descarte de una venta encolada en el dispositivo. La
     * venta nunca llegó al servidor, así que la bitácora es su único registro.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  array{created_at: ?string, total_centavos: ?int, last_error: ?string}  $datosCola
     */
    public function execute(
        Usuario $solicitante,
        string $clientUuid,
        string $motivo,
        array $payload,
        array $datosCola,
        ?string $pinAutorizacion = null,
    ): void {
        $this->ignorarTerminalInexistente();
        $autorizador = $this->autorizador($solicitante, $pinAutorizacion);

        DB::transaction(function () use ($solicitante, $autorizador, $clientUuid, $motivo, $payload, $datosCola): void {
            // Serializa descartes simultáneos de la misma venta para auditarla una sola vez.
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', [self::ACCION.':'.$clientUuid]);

            if (Orden::query()->where('client_uuid', $clientUuid)->exists()) {
                throw new DomainProblemException(409, 'VENTA_YA_REGISTRADA', 'La venta ya quedó registrada en el servidor; no se puede descartar.');
            }

            $yaDescartada = AuditLog::query()
                ->where('accion', self::ACCION)
                ->where('entidad_id', $clientUuid)
                ->exists();

            if ($yaDescartada) {
                return;
            }

            $ctx = $this->contextResolver->resolve();

            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $solicitante->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $ctx['terminal_id'],
                'modulo' => 'pos',
                'accion' => self::ACCION,
                'paso' => 'venta_descartada',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.ordenes',
                'entidad_id' => $clientUuid,
                'payload' => [
                    'autorizado_por_id' => $autorizador->id,
                    'venta' => $this->sinPin($payload),
                    ...$datosCola,
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
                'motivo' => $motivo,
            ]);
        });
    }

    /**
     * Un dispositivo puede conservar el id de una terminal que no existe; la
     * bitácora (también la del PIN) la deja en null en vez de violar la llave foránea.
     */
    private function ignorarTerminalInexistente(): void
    {
        $terminalId = Context::get('terminal_id');

        if ($terminalId !== null && ! Terminal::withTrashed()->whereKey($terminalId)->exists()) {
            Context::forget('terminal_id');
        }
    }

    private function autorizador(Usuario $solicitante, ?string $pin): Usuario
    {
        if (! $solicitante->can('pos.ordenes.crear')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para descartar ventas.');
        }

        if ($solicitante->can('pos.ordenes.cancelar')) {
            return $solicitante;
        }

        if ($pin === null || $pin === '') {
            throw new DomainProblemException(403, 'PIN_AUTORIZACION_REQUERIDO', 'Se requiere el PIN de un supervisor para descartar la venta.');
        }

        $autorizador = $this->verificarPin->execute($solicitante, $pin, self::ACCION);

        if (! $autorizador->can('pos.ordenes.cancelar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'El autorizador no tiene permiso para descartar ventas.');
        }

        return $autorizador;
    }

    /**
     * @param  array<array-key, mixed>  $datos
     * @return array<array-key, mixed>
     */
    private function sinPin(array $datos): array
    {
        unset($datos['pin_autorizacion']);

        return array_map(fn (mixed $valor): mixed => is_array($valor) ? $this->sinPin($valor) : $valor, $datos);
    }
}
