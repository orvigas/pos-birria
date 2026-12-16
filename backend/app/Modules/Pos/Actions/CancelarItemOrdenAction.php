<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Models\MotivoCancelacion;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OrdenItemCancelacion;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class CancelarItemOrdenAction
{
    public function __construct(
        private VerificarPinAutorizacionAction $verificarPin,
        private AuditContextResolver $contextResolver,
    ) {}

    public function execute(
        Usuario $solicitante,
        Orden $orden,
        OrdenItem $item,
        int $motivoId,
        string $pinAutorizacion,
        ?bool $reingresaStock = null,
        ?string $detalle = null,
    ): Orden {
        $autorizador = $this->verificarPin->execute($solicitante, $pinAutorizacion, 'cancelar_item_orden');

        if (! $autorizador->can('pos.ordenes.cancelar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'El autorizador no tiene permiso para cancelar ítems.');
        }

        return DB::transaction(function () use ($solicitante, $autorizador, $orden, $item, $motivoId, $reingresaStock, $detalle): Orden {
            /** @var Orden $lockedOrden */
            $lockedOrden = Orden::query()
                ->with(['estado', 'items', 'turnoCaja'])
                ->lockForUpdate()
                ->findOrFail($orden->id);

            if (! in_array($lockedOrden->estado?->codigo, ['ABIERTA', 'EN_COCINA'], true)) {
                throw new DomainProblemException(
                    409,
                    'ORDEN_NO_MODIFICABLE',
                    'Solo se pueden cancelar ítems individuales en órdenes abiertas.',
                );
            }

            /** @var ?OrdenItem $lockedItem */
            $lockedItem = $lockedOrden->items->firstWhere('id', $item->id);
            if ($lockedItem === null) {
                throw new DomainProblemException(404, 'ITEM_NO_ENCONTRADO', 'El ítem no pertenece a esta orden.');
            }

            if ($lockedItem->estado === EstadoOrdenItem::Cancelado) {
                throw new DomainProblemException(409, 'ITEM_YA_CANCELADO', 'El ítem ya fue cancelado.');
            }

            /** @var ?MotivoCancelacion $motivo */
            $motivo = MotivoCancelacion::query()->where('activo', true)->find($motivoId);
            if ($motivo === null) {
                throw new DomainProblemException(422, 'MOTIVO_INVALIDO', 'Motivo de cancelación inválido o inactivo.');
            }

            $reingresa = $reingresaStock ?? $motivo->reingresa_stock_default;

            OrdenItemCancelacion::query()->create([
                'orden_item_id' => $lockedItem->id,
                'motivo_id' => $motivo->id,
                'solicitado_por_id' => $solicitante->id,
                'autorizado_por_id' => $autorizador->id,
                'reingresa_stock' => $reingresa,
                'detalle' => $detalle,
            ]);

            $lockedItem->update(['estado' => EstadoOrdenItem::Cancelado]);

            // Recalcular totales de la orden con ítems activos restantes
            $itemsActivos = OrdenItem::query()
                ->where('orden_id', $lockedOrden->id)
                ->where('estado', EstadoOrdenItem::Activo)
                ->get();

            /** @var numeric-string $subtotal */
            $subtotal = '0.00';
            /** @var numeric-string $impuestos */
            $impuestos = '0.00';

            foreach ($itemsActivos as $it) {
                /** @var numeric-string $linea */
                $linea = (string) $it->subtotal_mxn;
                $subtotal = bcadd($subtotal, $linea, 2);

                /** @var numeric-string $tasa */
                $tasa = (string) $it->tasa_iva_snapshot;
                if (bccomp($tasa, '0.0000', 4) > 0) {
                    $base = bcdiv($linea, bcadd('1', $tasa, 4), 2);
                    $impuestos = bcadd($impuestos, bcsub($linea, $base, 2), 2);
                }
            }

            /** @var numeric-string $descuento */
            $descuento = (string) $lockedOrden->descuento_mxn;
            if (bccomp($descuento, $subtotal, 2) > 0) {
                $descuento = $subtotal;
            }
            $total = bcsub($subtotal, $descuento, 2);

            $lockedOrden->update([
                'subtotal_mxn' => $subtotal,
                'impuestos_mxn' => $impuestos,
                'descuento_mxn' => $descuento,
                'total_mxn' => $total,
            ]);

            $ctx = $this->contextResolver->resolve();

            OutboxEvent::query()->create([
                'event_type' => 'pos.orden_item.cancelado',
                'aggregate_id' => $lockedItem->id,
                'correlation_id' => $ctx['correlation_id'],
                'payload' => [
                    'orden_id' => $lockedOrden->id,
                    'orden_item_id' => $lockedItem->id,
                    'producto_id' => $lockedItem->producto_id,
                    'cantidad' => $lockedItem->cantidad,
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
                'accion' => 'cancelar_item_orden',
                'paso' => 'item_cancelado',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.orden_items',
                'entidad_id' => (string) $lockedItem->id,
                'payload' => [
                    'orden_id' => $lockedOrden->id,
                    'folio' => $lockedOrden->folio,
                    'nombre_snapshot' => $lockedItem->nombre_snapshot,
                    'reingresa_stock' => $reingresa,
                    'autorizado_por_id' => $autorizador->id,
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
                'motivo' => $detalle ?? $motivo->nombre,
            ]);

            return $lockedOrden->load(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'pagos.metodoPago', 'cancelacion.motivo']);
        });
    }
}
