<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Resources;

use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\ComboGrupoOpcion;
use App\Modules\Catalogo\Models\ComboItem;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Producto */
class ProductoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'codigo_barras' => $this->codigo_barras,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'tipo' => $this->tipo->value,
            'precio_base_mxn' => $this->precio_base_mxn,
            'tasa_iva' => $this->tasa_iva,
            'activo' => $this->activo,
            'categorias' => $this->whenLoaded('categorias', fn (): array => $this->categorias->map(static fn ($c): array => [
                'id' => $c->id,
                'nombre' => $c->nombre,
            ])->values()->all()),
            'modificadores' => $this->whenLoaded('modificadores', fn (): array => $this->modificadores->map(static fn ($m): array => [
                'id' => $m->id,
                'nombre' => $m->nombre,
                'precio_extra_mxn' => $m->precio_extra_mxn,
            ])->values()->all()),
            'combo_items' => $this->whenLoaded('componentesCombo', fn (): array => $this->componentesCombo->map(static function (Producto $comp): array {
                /** @var ComboItem $pivot */
                $pivot = $comp->pivot;

                return [
                    'componente_producto_id' => $comp->id,
                    'nombre' => $comp->nombre,
                    'cantidad' => $pivot->cantidad,
                ];
            })->values()->all()),
            'combo_grupos' => $this->whenLoaded('gruposCombo', fn (): array => $this->gruposCombo->map(static fn (ComboGrupo $g): array => [
                'id' => $g->id,
                'nombre' => $g->nombre,
                'cantidad_requerida' => $g->cantidad_requerida,
                'orden_display' => $g->orden_display,
                'opciones' => $g->opciones->map(static function (Producto $op): array {
                    /** @var ComboGrupoOpcion $pivot */
                    $pivot = $op->pivot;

                    return [
                        'producto_id' => $op->id,
                        'nombre' => $op->nombre,
                        'precio_extra_mxn' => $pivot->precio_extra_mxn,
                        'activo' => $pivot->activo,
                    ];
                })->values()->all(),
            ])->values()->all()),
            'links' => [
                'self' => route('api.v1.catalogo.productos.show', ['producto' => $this->id]),
            ],
        ];
    }
}
