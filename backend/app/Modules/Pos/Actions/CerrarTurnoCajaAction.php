<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final readonly class CerrarTurnoCajaAction
{
    public function __construct(
        private CalcularResumenTurnoAction $calcularResumen,
        private AuditContextResolver $contextResolver,
    ) {}

    public function execute(
        Usuario $usuario,
        TurnoCaja $turno,
        string $efectivoContadoCierreMxn,
        ?string $notas = null,
    ): TurnoCaja {
        if (! $usuario->can('pos.turno.cerrar')) {
            throw new AccessDeniedHttpException('No tienes permiso para cerrar turno de caja.');
        }

        return DB::transaction(function () use ($usuario, $turno, $efectivoContadoCierreMxn, $notas): TurnoCaja {
            /** @var TurnoCaja $lockedTurno */
            $lockedTurno = TurnoCaja::query()
                ->with('movimientos')
                ->lockForUpdate()
                ->findOrFail($turno->id);

            if ($lockedTurno->estado === EstadoTurnoCaja::Cerrado) {
                throw new ConflictHttpException('El turno de caja ya se encuentra cerrado.');
            }

            $lockedTurno->update([
                'usuario_cierre_id' => $usuario->id,
                'efectivo_contado_cierre_mxn' => $efectivoContadoCierreMxn,
                'estado' => EstadoTurnoCaja::Cerrado,
                'cerrado_en' => now(),
                'notas' => $notas ?? $lockedTurno->notas,
            ]);

            $resumen = $this->calcularResumen->execute($lockedTurno);
            $ctx = $this->contextResolver->resolve();

            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $usuario->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $lockedTurno->terminal_id,
                'modulo' => 'pos',
                'accion' => 'cerrar_turno',
                'paso' => 'arqueo_completado',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.turnos_caja',
                'entidad_id' => (string) $lockedTurno->id,
                'payload' => $resumen,
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
            ]);

            return $lockedTurno->load(['terminal', 'horario', 'usuarioApertura', 'usuarioCierre', 'movimientos.usuario']);
        });
    }
}
