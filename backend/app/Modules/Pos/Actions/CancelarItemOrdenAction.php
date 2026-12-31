<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Marketing\Models\Cupon;
use App\Modules\Marketing\Services\CuponService;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MotivoCancelacion;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenCancelacion;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OrdenItemCancelacion;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class CancelarItemOrdenAction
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

        $actualizada = DB::transaction(function () use ($solicitante, $autorizador, $orden, $item, $motivoId, $reingresaStock, $detalle): Orden {
            /** @var Orden $lockedOrden */
            $lockedOrden = Orden::query()
                ->with(['estado', 'canalVenta', 'items', 'turnoCaja'])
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
            $ctx = $this->contextResolver->resolve();

            $cancelar = fn (OrdenItem $aCancelar, ?string $nota) => $this->cancelarItem(
                $lockedOrden, $aCancelar, $motivo, $solicitante, $autorizador, $reingresa, $nota, $ctx,
            );

            $cancelar($lockedItem, $detalle);

            $cupon = $this->cuponService->reservadoEnOrden($lockedOrden->id);
            $cuponLiberado = false;

            if ($cupon !== null) {
                $regalo = $this->itemRegalo($lockedOrden, $cupon);

                if ($this->cuponDejaDeAplicar($lockedOrden, $cupon, $regalo)) {
                    if ($regalo !== null && $regalo->estado === EstadoOrdenItem::Activo) {
                        $cancelar($regalo, "Regalo retirado: cupón {$cupon->codigo} liberado");
                    }

                    $this->cuponService->liberarPorOrden($lockedOrden->id);
                    $cuponLiberado = true;
                }
            }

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
            $descuento = $cuponLiberado ? '0.00' : (string) $lockedOrden->descuento_mxn;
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

            if ($itemsActivos->isEmpty()) {
                $this->cancelarOrdenVacia($lockedOrden, $motivo, $solicitante, $autorizador, $detalle, $ctx);
            }

            return $lockedOrden->load(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'pagos.metodoPago', 'cancelacion.motivo']);
        });

        if ($actualizada->estado?->codigo === 'CANCELADA') {
            $waId = $actualizada->contactoWhatsapp()->value('wa_id');
            if (is_string($waId) && $waId !== '') {
                $this->sessionRepository->clearSiPerteneceAOrden($waId, $actualizada->id);
            }
        }

        return $actualizada;
    }

    /**
     * El regalo lo crea CrearOrdenAction al final, con el producto del cupón y la nota 'Cupón <codigo>'.
     */
    private function itemRegalo(Orden $orden, Cupon $cupon): ?OrdenItem
    {
        return $orden->items
            ->where('producto_id', $cupon->producto_regalo_id)
            ->where('notas', 'Cupón '.$cupon->codigo)
            ->sortByDesc('id')
            ->first();
    }

    private function cuponDejaDeAplicar(Orden $orden, Cupon $cupon, ?OrdenItem $regalo): bool
    {
        if ($regalo === null || $regalo->estado !== EstadoOrdenItem::Activo) {
            return true;
        }

        $otros = $orden->items
            ->where('estado', EstadoOrdenItem::Activo)
            ->where('id', '!=', $regalo->id);

        if ($otros->isEmpty()) {
            return true;
        }

        /** @var numeric-string $subtotalSinRegalo */
        $subtotalSinRegalo = '0.00';
        foreach ($otros as $otro) {
            /** @var numeric-string $linea */
            $linea = (string) $otro->subtotal_mxn;
            $subtotalSinRegalo = bcadd($subtotalSinRegalo, $linea, 2);
        }

        $minimo = number_format($this->cuponService->consumoMinimoParaHoy($cupon->campana), 2, '.', '');

        return bccomp($subtotalSinRegalo, $minimo, 2) < 0;
    }

    /**
     * @param  array{correlation_id: string, rol_snapshot: ?string, ip_address: ?string, user_agent: ?string}  $ctx
     */
    private function cancelarItem(
        Orden $orden,
        OrdenItem $item,
        MotivoCancelacion $motivo,
        Usuario $solicitante,
        Usuario $autorizador,
        bool $reingresa,
        ?string $detalle,
        array $ctx,
    ): void {
        OrdenItemCancelacion::query()->create([
            'orden_item_id' => $item->id,
            'motivo_id' => $motivo->id,
            'solicitado_por_id' => $solicitante->id,
            'autorizado_por_id' => $autorizador->id,
            'reingresa_stock' => $reingresa,
            'detalle' => $detalle,
        ]);

        $item->update(['estado' => EstadoOrdenItem::Cancelado]);

        OutboxEvent::query()->create([
            'event_type' => 'pos.orden_item.cancelado',
            'aggregate_id' => $item->id,
            'correlation_id' => $ctx['correlation_id'],
            'payload' => [
                'orden_id' => $orden->id,
                'orden_item_id' => $item->id,
                'producto_id' => $item->producto_id,
                'cantidad' => $item->cantidad,
                'motivo_id' => $motivo->id,
                'reingresa_stock' => $reingresa,
                'autorizado_por_id' => $autorizador->id,
            ],
        ]);

        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $solicitante->id,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $orden->turnoCaja->terminal_id,
            'modulo' => 'pos',
            'accion' => 'cancelar_item_orden',
            'paso' => 'item_cancelado',
            'estado' => EstadoAuditLog::Ok,
            'entidad' => 'pos.orden_items',
            'entidad_id' => (string) $item->id,
            'payload' => [
                'orden_id' => $orden->id,
                'folio' => $orden->folio,
                'nombre_snapshot' => $item->nombre_snapshot,
                'reingresa_stock' => $reingresa,
                'autorizado_por_id' => $autorizador->id,
            ],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
            'motivo' => $detalle ?? $motivo->nombre,
        ]);
    }

    /**
     * Una orden sin ítems activos se cierra como cancelada; el stock ya lo resolvió cada ítem.
     *
     * @param  array{correlation_id: string, rol_snapshot: ?string, ip_address: ?string, user_agent: ?string}  $ctx
     */
    private function cancelarOrdenVacia(
        Orden $orden,
        MotivoCancelacion $motivo,
        Usuario $solicitante,
        Usuario $autorizador,
        ?string $detalle,
        array $ctx,
    ): void {
        OrdenCancelacion::query()->create([
            'orden_id' => $orden->id,
            'motivo_id' => $motivo->id,
            'solicitado_por_id' => $solicitante->id,
            'autorizado_por_id' => $autorizador->id,
            'reingresa_stock' => false,
            'detalle' => $detalle,
        ]);

        $orden->update([
            'estado_id' => EstadoOrden::query()->where('codigo', 'CANCELADA')->firstOrFail()->id,
            'estado_operativo' => Orden::OPERATIVO_CANCELADA,
            'expira_en' => null,
        ]);

        OutboxEvent::query()->create([
            'event_type' => 'pos.orden.cancelada',
            'aggregate_id' => $orden->id,
            'correlation_id' => $ctx['correlation_id'],
            'payload' => [
                'orden_id' => $orden->id,
                'folio' => $orden->folio,
                'motivo_id' => $motivo->id,
                'reingresa_stock' => false,
                'autorizado_por_id' => $autorizador->id,
            ],
        ]);

        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $solicitante->id,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $orden->turnoCaja->terminal_id,
            'modulo' => 'pos',
            'accion' => 'cancelar_orden',
            'paso' => 'orden_cancelada',
            'estado' => EstadoAuditLog::Ok,
            'entidad' => 'pos.ordenes',
            'entidad_id' => (string) $orden->id,
            'payload' => [
                'folio' => $orden->folio,
                'motivo' => $motivo->nombre,
                'reingresa_stock' => false,
                'autorizado_por_id' => $autorizador->id,
            ],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
            'motivo' => $detalle ?? $motivo->nombre,
        ]);

        PosAlertVersion::bumpCaja($orden->turno_caja_id);
        if ($orden->canalVenta?->codigo === 'WHATSAPP') {
            PosAlertVersion::bump($orden->turno_caja_id);
        }
    }
}
