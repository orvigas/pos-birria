<?php

declare(strict_types=1);

namespace App\Modules\Recetas\Actions;

use App\Modules\Inventario\Actions\RegistrarMovimientoInventarioAction;
use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Inventario\Enums\TipoOperacionOrigenPos;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\MovimientoOrigenPos;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Recetas\Models\ModificadorInsumo;
use App\Modules\Recetas\Models\Receta;
use App\Modules\Recetas\Models\RecetaEmpaqueCanal;
use Illuminate\Support\Facades\DB;

final readonly class ProcesarOutboxInventarioAction
{
    /** @var list<string> */
    private const EVENTOS_SOPORTADOS = [
        'pos.orden.cobrada',
        'pos.orden.cancelada',
        'pos.orden_item.cancelado',
    ];

    public function __construct(
        private RegistrarMovimientoInventarioAction $registrarMovimiento,
    ) {}

    public function execute(int $limit = 50): int
    {
        $ids = OutboxEvent::query()
            ->pendientes()
            ->whereIn('event_type', self::EVENTOS_SOPORTADOS)
            ->limit($limit)
            ->pluck('id')
            ->all();

        $procesados = 0;

        foreach ($ids as $eventId) {
            $ok = DB::transaction(function () use ($eventId): bool {
                /** @var ?OutboxEvent $event */
                $event = OutboxEvent::query()
                    ->whereKey($eventId)
                    ->whereNull('procesado_en')
                    ->lock('for update skip locked')
                    ->first();

                if ($event === null) {
                    return false;
                }

                match ($event->event_type) {
                    'pos.orden.cobrada' => $this->procesarOrdenCobrada($event),
                    'pos.orden.cancelada', 'pos.orden_item.cancelado' => $this->procesarCancelacion($event),
                    default => null,
                };

                $event->update(['procesado_en' => now()]);

                return true;
            });

            if ($ok) {
                $procesados++;
            }
        }

        return $procesados;
    }

    private function procesarOrdenCobrada(OutboxEvent $event): void
    {
        $payload = $event->payload;
        $ordenId = isset($payload['orden_id']) && is_numeric($payload['orden_id'])
            ? (int) $payload['orden_id']
            : (int) $event->aggregate_id;

        /** @var ?Orden $orden */
        $orden = Orden::query()
            ->with(['items.componentes', 'items.modificadores', 'items.cancelacion', 'canalVenta'])
            ->find($ordenId);

        if ($orden === null) {
            return;
        }

        foreach ($orden->items as $item) {
            if ($this->itemCanceladoAntesDelCobro($item, $event)) {
                continue;
            }

            $consumos = $this->calcularConsumosItem($item, $orden->canal_venta_id);

            foreach ($consumos as $insumoId => $cantidadTotal) {
                if (bccomp($cantidadTotal, '0.0000', 4) <= 0) {
                    continue;
                }

                $yaRegistrado = MovimientoOrigenPos::query()
                    ->where('orden_item_id', $item->id)
                    ->where('insumo_id', $insumoId)
                    ->where('tipo_operacion', TipoOperacionOrigenPos::Venta)
                    ->exists();

                if ($yaRegistrado) {
                    continue;
                }

                /** @var ?Insumo $insumo */
                $insumo = Insumo::query()->withTrashed()->find($insumoId);
                if ($insumo === null) {
                    continue;
                }

                $deltaNegativo = bcmul($cantidadTotal, '-1', 4);
                /** @var numeric-string $costo */
                $costo = (string) $insumo->costo_unitario_promedio_mxn;

                $this->registrarMovimiento->execute(
                    insumo: $insumo,
                    tipo: TipoMovimientoInventario::SalidaVentaPos,
                    cantidad: $deltaNegativo,
                    costoUnitarioMxn: $costo,
                    usuarioId: $orden->usuario_id,
                    notas: "Venta POS {$orden->folio}",
                    ordenItemId: $item->id,
                    tipoOperacionPos: TipoOperacionOrigenPos::Venta,
                );
            }
        }
    }

    private function procesarCancelacion(OutboxEvent $event): void
    {
        $payload = $event->payload;
        $reingresaStock = (bool) ($payload['reingresa_stock'] ?? false);

        if (! $reingresaStock) {
            return;
        }

        if ($event->event_type === 'pos.orden_item.cancelado') {
            $itemId = isset($payload['orden_item_id']) && is_numeric($payload['orden_item_id'])
                ? (int) $payload['orden_item_id']
                : (int) $event->aggregate_id;
            $itemIds = $itemId > 0 ? [$itemId] : [];
        } else {
            $ordenId = isset($payload['orden_id']) && is_numeric($payload['orden_id'])
                ? (int) $payload['orden_id']
                : (int) $event->aggregate_id;
            $itemIds = OrdenItem::query()
                ->where('orden_id', $ordenId)
                ->pluck('id')
                ->all();
        }

        if ($itemIds === []) {
            return;
        }

        $origenesVenta = MovimientoOrigenPos::query()
            ->with(['movimiento', 'insumo'])
            ->whereIn('orden_item_id', $itemIds)
            ->where('tipo_operacion', TipoOperacionOrigenPos::Venta)
            ->get();

        $folio = is_string($payload['folio'] ?? null)
            ? $payload['folio']
            : '#'.($payload['orden_id'] ?? $event->aggregate_id);
        $autorizadoPorId = isset($payload['autorizado_por_id']) && is_numeric($payload['autorizado_por_id'])
            ? (int) $payload['autorizado_por_id']
            : null;

        foreach ($origenesVenta as $origen) {
            $yaRevertido = MovimientoOrigenPos::query()
                ->where('orden_item_id', $origen->orden_item_id)
                ->where('insumo_id', $origen->insumo_id)
                ->where('tipo_operacion', TipoOperacionOrigenPos::ReversoCancelacion)
                ->exists();

            if ($yaRevertido) {
                continue;
            }

            $movimiento = $origen->movimiento;
            $insumo = $origen->insumo;
            if ($movimiento === null || $insumo === null) {
                continue;
            }

            /** @var numeric-string $cantidadPositiva */
            $cantidadPositiva = ltrim((string) $movimiento->cantidad, '-');
            if (bccomp($cantidadPositiva, '0.0000', 4) <= 0) {
                continue;
            }

            /** @var numeric-string $costo */
            $costo = (string) $movimiento->costo_unitario_mxn;

            $this->registrarMovimiento->execute(
                insumo: $insumo,
                tipo: TipoMovimientoInventario::ReversoCancelacionPos,
                cantidad: $cantidadPositiva,
                costoUnitarioMxn: $costo,
                usuarioId: $autorizadoPorId,
                notas: "Reverso cancelación {$folio}",
                ordenItemId: $origen->orden_item_id,
                tipoOperacionPos: TipoOperacionOrigenPos::ReversoCancelacion,
            );
        }
    }

    private function itemCanceladoAntesDelCobro(OrdenItem $item, OutboxEvent $event): bool
    {
        if ($item->estado !== EstadoOrdenItem::Cancelado) {
            return false;
        }

        if ($item->cancelacion === null) {
            return false;
        }

        return $item->cancelacion->cancelado_en->lessThanOrEqualTo($event->creado_en);
    }

    /**
     * @return array<int, numeric-string>
     */
    private function calcularConsumosItem(OrdenItem $item, ?int $canalVentaId): array
    {
        /** @var array<int, numeric-string> $consumos */
        $consumos = [];
        $esCombo = $item->componentes->isNotEmpty();

        // 1. Recetas base (componentes si es combo, o producto simple directo)
        if ($esCombo) {
            foreach ($item->componentes as $componente) {
                $this->acumularRecetaProducto($consumos, $componente->componente_producto_id, $componente->cantidad);
            }
        } else {
            $this->acumularRecetaProducto($consumos, $item->producto_id, $item->cantidad);
        }

        // 2. Modificadores del ítem
        foreach ($item->modificadores as $modificador) {
            $modInsumos = ModificadorInsumo::query()
                ->where('modificador_id', $modificador->modificador_id)
                ->get();

            foreach ($modInsumos as $modInsumo) {
                /** @var numeric-string $base */
                $base = (string) $modInsumo->cantidad_base;
                $cantidad = bcmul($base, (string) $item->cantidad, 4);
                $this->acumularConsumo($consumos, $modInsumo->insumo_id, $cantidad);
            }
        }

        // 3. Empaques por canal (precedencia: empaque del combo > empaque de componentes)
        if ($canalVentaId !== null) {
            if ($esCombo) {
                $empaquesCombo = RecetaEmpaqueCanal::query()
                    ->where('producto_id', $item->producto_id)
                    ->where('canal_venta_id', $canalVentaId)
                    ->get();

                if ($empaquesCombo->isNotEmpty()) {
                    foreach ($empaquesCombo as $empaque) {
                        /** @var numeric-string $base */
                        $base = (string) $empaque->cantidad_base;
                        $cantidad = bcmul($base, (string) $item->cantidad, 4);
                        $this->acumularConsumo($consumos, $empaque->insumo_id, $cantidad);
                    }
                } else {
                    foreach ($item->componentes as $componente) {
                        $this->acumularEmpaqueProducto($consumos, $componente->componente_producto_id, $canalVentaId, $componente->cantidad);
                    }
                }
            } else {
                $this->acumularEmpaqueProducto($consumos, $item->producto_id, $canalVentaId, $item->cantidad);
            }
        }

        return $consumos;
    }

    /**
     * @param  array<int, numeric-string>  $consumos
     */
    private function acumularRecetaProducto(array &$consumos, int $productoId, int $cantidadVendida): void
    {
        /** @var ?Receta $receta */
        $receta = Receta::query()
            ->with('items')
            ->where('producto_id', $productoId)
            ->where('activa', true)
            ->first();

        if ($receta === null) {
            return;
        }

        /** @var numeric-string $rendimiento */
        $rendimiento = (string) $receta->rendimiento_porciones;
        if (bccomp($rendimiento, '0.0000', 4) <= 0) {
            return;
        }

        foreach ($receta->items as $recetaItem) {
            /** @var numeric-string $base */
            $base = (string) $recetaItem->cantidad_base;
            $totalBase = bcmul($base, (string) $cantidadVendida, 6);
            $consumo = bcdiv($totalBase, $rendimiento, 4);
            $this->acumularConsumo($consumos, $recetaItem->insumo_id, $consumo);
        }
    }

    /**
     * @param  array<int, numeric-string>  $consumos
     */
    private function acumularEmpaqueProducto(array &$consumos, int $productoId, int $canalVentaId, int $cantidadVendida): void
    {
        $empaques = RecetaEmpaqueCanal::query()
            ->where('producto_id', $productoId)
            ->where('canal_venta_id', $canalVentaId)
            ->get();

        foreach ($empaques as $empaque) {
            /** @var numeric-string $base */
            $base = (string) $empaque->cantidad_base;
            $cantidad = bcmul($base, (string) $cantidadVendida, 4);
            $this->acumularConsumo($consumos, $empaque->insumo_id, $cantidad);
        }
    }

    /**
     * @param  array<int, numeric-string>  $consumos
     * @param  numeric-string  $delta
     */
    private function acumularConsumo(array &$consumos, int $insumoId, string $delta): void
    {
        $previo = $consumos[$insumoId] ?? '0.0000';
        $consumos[$insumoId] = bcadd($previo, $delta, 4);
    }
}
