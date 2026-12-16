<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Pos\Models\CajaMovimiento;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final readonly class RegistrarMovimientoCajaAction
{
    public function __construct(
        private VerificarPinAutorizacionAction $verificarPin,
        private AuditContextResolver $contextResolver,
    ) {}

    public function execute(
        Usuario $usuario,
        TurnoCaja $turno,
        TipoCajaMovimiento $tipo,
        string $concepto,
        string $montoMxn,
        ?string $pinAutorizacion = null,
    ): CajaMovimiento {
        $autorizadorId = null;

        if (! $usuario->can('pos.caja.movimientos')) {
            if ($pinAutorizacion === null || $pinAutorizacion === '') {
                throw new AccessDeniedHttpException('Se requiere permiso de supervisor o PIN de autorización para registrar movimientos de caja.');
            }

            $autorizador = $this->verificarPin->execute($usuario, $pinAutorizacion, "Movimiento de caja: {$concepto}");
            $autorizadorId = $autorizador->id;
        }

        return DB::transaction(function () use ($usuario, $turno, $tipo, $concepto, $montoMxn, $autorizadorId): CajaMovimiento {
            /** @var TurnoCaja $lockedTurno */
            $lockedTurno = TurnoCaja::query()->lockForUpdate()->findOrFail($turno->id);

            if ($lockedTurno->estado !== EstadoTurnoCaja::Abierto) {
                throw new ConflictHttpException('Solo se pueden registrar movimientos en un turno de caja abierto.');
            }

            $movimiento = CajaMovimiento::query()->create([
                'turno_caja_id' => $lockedTurno->id,
                'usuario_id' => $usuario->id,
                'tipo' => $tipo,
                'concepto' => $concepto,
                'monto_mxn' => $montoMxn,
            ]);

            $ctx = $this->contextResolver->resolve();
            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $usuario->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $lockedTurno->terminal_id,
                'modulo' => 'pos',
                'accion' => 'caja_movimiento',
                'paso' => $tipo->value,
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.caja_movimientos',
                'entidad_id' => (string) $movimiento->id,
                'payload' => [
                    'turno_caja_id' => $lockedTurno->id,
                    'tipo' => $tipo->value,
                    'concepto' => $concepto,
                    'monto_mxn' => $montoMxn,
                    'autorizado_por_id' => $autorizadorId ?? $usuario->id,
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
            ]);

            return $movimiento->load('usuario');
        });
    }
}
