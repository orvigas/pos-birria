<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Catalogo\Services\ServicioEstadoService;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Models\TurnoCierreAnticipado;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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
        bool $cierreAnticipado = false,
        ?string $motivoCierreAnticipado = null,
        ?string $mensajePublico = null,
    ): TurnoCaja {
        if (! $usuario->can('pos.turno.cerrar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para cerrar turno de caja.');
        }

        $cerrado = DB::transaction(function () use (
            $usuario,
            $turno,
            $efectivoContadoCierreMxn,
            $notas,
            $cierreAnticipado,
            $motivoCierreAnticipado,
            $mensajePublico,
        ): TurnoCaja {
            /** @var TurnoCaja $lockedTurno */
            $lockedTurno = TurnoCaja::query()
                ->with('movimientos')
                ->lockForUpdate()
                ->findOrFail($turno->id);

            if ($lockedTurno->estado === EstadoTurnoCaja::Cerrado) {
                throw new DomainProblemException(409, 'TURNO_YA_CERRADO', 'El turno de caja ya se encuentra cerrado.');
            }

            // PENDIENTE_PAGO no bloquea: la vista de caja solo avisa.
            $sinTerminar = $lockedTurno->ordenes()
                ->whereHas('estado', static fn ($q) => $q->whereIn('codigo', ['ABIERTA', 'EN_COCINA']))
                ->orderBy('id')
                ->pluck('folio');

            if ($sinTerminar->isNotEmpty()) {
                $folios = $sinTerminar->take(10)->implode(', ');
                $resto = $sinTerminar->count() > 10 ? ' y '.($sinTerminar->count() - 10).' más' : '';

                throw new DomainProblemException(409, 'ORDENES_ABIERTAS', "No se puede cerrar el turno: hay {$sinTerminar->count()} orden(es) abierta(s) o en cocina ({$folios}{$resto}). Cóbralas o cancélalas en la pestaña Órdenes.");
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

            if ($cierreAnticipado) {
                $motivosValidos = [
                    TurnoCierreAnticipado::MOTIVO_SIN_PRODUCTO,
                    TurnoCierreAnticipado::MOTIVO_CIERRE_TEMPRANO,
                    TurnoCierreAnticipado::MOTIVO_OTRO,
                ];
                $motivo = in_array($motivoCierreAnticipado, $motivosValidos, true)
                    ? $motivoCierreAnticipado
                    : TurnoCierreAnticipado::MOTIVO_CIERRE_TEMPRANO;

                $mensajeLimpio = $mensajePublico !== null ? trim($mensajePublico) : '';
                $mensajeFinal = $mensajeLimpio !== ''
                    ? $mensajeLimpio
                    : ServicioEstadoService::MENSAJE_CIERRE_GENERICO;

                $fechaOperativa = CarbonImmutable::now(ServicioEstadoService::TZ)->toDateString();

                TurnoCierreAnticipado::query()->create([
                    'turno_caja_id' => $lockedTurno->id,
                    'fecha_operativa' => $fechaOperativa,
                    'motivo' => $motivo,
                    'mensaje_publico' => $mensajeFinal,
                    'creado_por_id' => $usuario->id,
                    'creado_en' => now(),
                ]);

                AuditLog::query()->create([
                    'correlation_id' => $ctx['correlation_id'],
                    'usuario_id' => $usuario->id,
                    'rol_snapshot' => $ctx['rol_snapshot'],
                    'terminal_id' => $lockedTurno->terminal_id,
                    'modulo' => 'pos',
                    'accion' => 'cierre_anticipado_turno',
                    'paso' => 'cierre_anticipado_registrado',
                    'estado' => EstadoAuditLog::Ok,
                    'entidad' => 'pos.turno_cierres_anticipados',
                    'entidad_id' => (string) $lockedTurno->id,
                    'payload' => [
                        'fecha_operativa' => $fechaOperativa,
                        'motivo' => $motivo,
                        'mensaje_publico' => $mensajeFinal,
                    ],
                    'ip_address' => $ctx['ip_address'],
                    'user_agent' => $ctx['user_agent'],
                ]);
            }

            return $lockedTurno->load([
                'terminal',
                'horario',
                'usuarioApertura',
                'usuarioCierre',
                'movimientos.usuario',
                'cierreAnticipado',
            ]);
        });

        if ($cierreAnticipado) {
            CatalogoCacheVersion::bump();
        }

        return $cerrado;
    }
}
