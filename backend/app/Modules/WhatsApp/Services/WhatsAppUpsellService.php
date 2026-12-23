<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services;

use App\Modules\Catalogo\Models\ComboItem;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\ReglaUpsell;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\WhatsApp\Models\WhatsappUpsellEvento;

/**
 * Venta sugerida: como máximo una sugerencia por pedido (`draft_uuid`).
 *
 * @phpstan-type CatalogEntry array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool, categoria: string}
 */
final readonly class WhatsAppUpsellService
{
    public function __construct(
        private ConfiguracionService $configuracion,
    ) {}

    /**
     * Elige la regla aplicable al carrito y deja registrada la oferta.
     *
     * @param  list<array{producto_id: int, opciones_combo: list<array{producto_id: int}>}>  $cart
     * @param  list<CatalogEntry>  $catalog  Productos vendibles ahora (menú vigente, activos, no agotados)
     * @return ?array{mensaje: string, item: CatalogEntry}
     */
    public function ofrecer(string $draftUuid, array $cart, array $catalog): ?array
    {
        if (! $this->configuracion->getBool('bot.upsell_activo', true)
            || WhatsappUpsellEvento::query()->where('draft_uuid', $draftUuid)->exists()) {
            return null;
        }

        $vendibles = [];
        foreach ($catalog as $entry) {
            if (! $entry['es_combo']) {
                $vendibles[$entry['producto_id']] = $entry;
            }
        }

        $ids = $this->expandirCarrito($cart);
        $categoriasPorProducto = Producto::query()
            ->whereIn('id', $ids)
            ->with('categorias:id')
            ->get()
            ->mapWithKeys(static fn (Producto $p): array => [$p->id => $p->categorias->pluck('id')->all()])
            ->all();
        $categoriasCarrito = array_merge([], ...array_values($categoriasPorProducto));

        $reglas = ReglaUpsell::query()
            ->where('activo', true)
            ->with(['exclusiones:id', 'productoOrigen.categorias:id', 'productoSugerido.categorias:id'])
            ->orderBy('prioridad')
            ->orderBy('id')
            ->get();

        foreach ($reglas as $regla) {
            $aplica = $regla->producto_origen_id !== null
                ? in_array($regla->producto_origen_id, $ids, true)
                : in_array($regla->categoria_origen_id, $categoriasCarrito, true);
            $item = $vendibles[$regla->producto_sugerido_id] ?? null;

            if (! $aplica || $item === null
                || in_array($regla->producto_sugerido_id, $ids, true)
                || $regla->exclusiones->pluck('id')->intersect($ids)->isNotEmpty()) {
                continue;
            }

            // Una categoría propia del sugerido (p. ej. Bebidas) ya presente en el carrito lo cubre
            $categoriasOrigen = $regla->producto_origen_id !== null
                ? ($regla->productoOrigen?->categorias->pluck('id')->all() ?? [])
                : [$regla->categoria_origen_id];
            $cubren = array_diff($regla->productoSugerido?->categorias->pluck('id')->all() ?? [], $categoriasOrigen);
            if (array_intersect($cubren, $categoriasCarrito) !== []) {
                continue;
            }

            WhatsappUpsellEvento::query()->create([
                'draft_uuid' => $draftUuid,
                'regla_id' => $regla->id,
                'producto_id' => $item['producto_id'],
                'precio_mxn' => $item['precio_mxn'],
                'respuesta' => 'ofrecida',
            ]);

            return ['mensaje' => $regla->mensaje_corto, 'item' => $item];
        }

        return null;
    }

    /** Cierra la oferta pendiente y devuelve el producto ofrecido (null si no había). */
    public function responder(string $draftUuid, bool $aceptada): ?int
    {
        $evento = WhatsappUpsellEvento::query()
            ->where('draft_uuid', $draftUuid)
            ->where('respuesta', 'ofrecida')
            ->first();

        $evento?->update(['respuesta' => $aceptada ? 'aceptada' : 'rechazada']);

        return $evento?->producto_id;
    }

    public function atribuirOrden(string $draftUuid, int $ordenId): void
    {
        WhatsappUpsellEvento::query()->where('draft_uuid', $draftUuid)->update(['orden_id' => $ordenId]);
    }

    /**
     * Productos del carrito más los que vienen dentro de sus combos.
     *
     * @param  list<array{producto_id: int, opciones_combo: list<array{producto_id: int}>}>  $cart
     * @return list<int>
     */
    private function expandirCarrito(array $cart): array
    {
        $ids = [];
        foreach ($cart as $item) {
            $ids[] = $item['producto_id'];
            foreach ($item['opciones_combo'] as $opcion) {
                $ids[] = $opcion['producto_id'];
            }
        }

        $componentes = ComboItem::query()->whereIn('combo_producto_id', $ids)->pluck('componente_producto_id')->all();

        return array_values(array_unique(array_map(intval(...), [...$ids, ...$componentes])));
    }
}
