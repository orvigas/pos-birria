<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Marketing\Services\CuponService;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MotivoCancelacion;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenCancelacion;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class CancelarOrdenAction
{
    public function __construct(
        private VerificarPinAutorizacionAction $verificarPin,
        private AuditContextResolver $contextResolver,
        private CuponService $cuponService,
        private WhatsAppSessionRepository $sessionRepository,
    ) {}

    public function execute(
        Usuario $solicitante,
        Orden $orden,
        int $motivoId,
        string $pinAutorizacion,
        ?bool $reingresaStock = null,
        ?string $detalle = null,
    ): Orden {
        $autorizador = $this->verificarPin->execute($solicitante, $pinAutorizacion, 'cancelar_orden');

        if (! $autorizador->can('pos.ordenes.cancelar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'El autorizador no tiene permiso para cancelar órdenes.');
        }

        $cancelada = DB::transaction(function () use ($solicitante, $autorizador, $orden, $motivoId, $reingresaStock, $detalle): Orden {
            /** @var Orden $lockedOrden */
            $lockedOrden = Orden::query()
                ->with(['estado', 'items.componentes', 'turnoCaja'])
                ->lockForUpdate()
                ->findOrFail($orden->id);

            if ($lockedOrden->estado?->codigo === 'CANCELADA') {
                throw new DomainProblemException(409, 'ORDEN_YA_CANCELADA', 'La orden ya se encuentra cancelada.');
            }

            /** @var ?MotivoCancelacion $motivo */
            $motivo = MotivoCancelacion::query()->where('activo', true)->find($motivoId);
            if ($motivo === null) {
                throw new DomainProblemException(422, 'MOTIVO_INVALIDO', 'Motivo de cancelación inválido o inactivo.');
            }

            $reingresa = $reingresaStock ?? $motivo->reingresa_stock_default;

            OrdenCancelacion::query()->create([
                'orden_id' => $lockedOrden->id,
                'motivo_id' => $motivo->id,
                'solicitado_por_id' => $solicitante->id,
                'autorizado_por_id' => $autorizador->id,
                'reingresa_stock' => $reingresa,
                'detalle' => $detalle,
            ]);

            $lockedOrden->items()
                ->where('estado', EstadoOrdenItem::Activo)
                ->update(['estado' => EstadoOrdenItem::Cancelado]);

            $estadoCancelada = EstadoOrden::query()->where('codigo', 'CANCELADA')->firstOrFail();
            $lockedOrden->update([
                'estado_id' => $estadoCancelada->id,
                'estado_operativo' => Orden::OPERATIVO_CANCELADA,
                'expira_en' => null,
            ]);

            $this->cuponService->liberarPorOrden($lockedOrden->id);

            $ctx = $this->contextResolver->resolve();

            OutboxEvent::query()->create([
                'event_type' => 'pos.orden.cancelada',
                'aggregate_id' => $lockedOrden->id,
                'correlation_id' => $ctx['correlation_id'],
                'payload' => [
                    'orden_id' => $lockedOrden->id,
                    'folio' => $lockedOrden->folio,
                    'motivo_id' => $motivo->id,
                    'reingresa_stock' => $reingresa,
                    'autorizado_por_id' => $autorizador->id,
                ],
            ]);

            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $solicitante->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $lockedOrden->turnoCaja->terminal_id,
                'modulo' => 'pos',
                'accion' => 'cancelar_orden',
                'paso' => 'orden_cancelada',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.ordenes',
                'entidad_id' => (string) $lockedOrden->id,
                'payload' => [
                    'folio' => $lockedOrden->folio,
                    'motivo' => $motivo->nombre,
                    'reingresa_stock' => $reingresa,
                    'autorizado_por_id' => $autorizador->id,
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
                'motivo' => $detalle ?? $motivo->nombre,
            ]);

            $ordenActualizada = $lockedOrden->load(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'pagos.metodoPago', 'cancelacion.motivo']);

            PosAlertVersion::bumpCaja($ordenActualizada->turno_caja_id);

            if ($ordenActualizada->canalVenta?->codigo === 'WHATSAPP') {
                PosAlertVersion::bump($ordenActualizada->turno_caja_id);
            }

            return $ordenActualizada;
        });

        $waId = $cancelada->contactoWhatsapp()->value('wa_id');
        if (is_string($waId) && $waId !== '') {
            $this->sessionRepository->clearSiPerteneceAOrden($waId, $cancelada->id);
        }

        return $cancelada;
    }
}
