<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Resources;

use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\ComboGrupoOpcion;
use App\Modules\Catalogo\Models\ComboItem;
use App\Modules\Catalogo\Models\Imagen;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\ProductoImagen;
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
            'agotado_hoy' => (bool) $this->agotado_hoy,
            'agotado_en' => $this->agotado_en?->toIso8601String(),
            'eliminado_en' => $this->eliminado_en?->toIso8601String(),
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
                'opciones' => $g->opciones->map(static function (Producto $op) use ($g): array {
                    /** @var ComboGrupoOpcion $pivot */
                    $pivot = $op->pivot;

                    return [
                        'producto_id' => $op->id,
                        'nombre' => $op->nombre,
                        'precio_extra_mxn' => $g->extraDe($op),
                        'activo' => $pivot->activo,
                    ];
                })->values()->all(),
            ])->values()->all()),
            'combo_grupo_ids' => $this->whenLoaded('opcionEnGrupos', fn (): array => $this->opcionEnGrupos->pluck('id')->values()->all()),
            'menu_ids' => $this->whenLoaded('menus', fn (): array => $this->menus->pluck('id')->values()->all()),
            'imagen_principal' => $this->whenLoaded('imagenes', function (): ?array {
                $principal = $this->imagenes->first();
                if ($principal === null) {
                    return null;
                }

                return [
                    'id' => $principal->id,
                    'url' => $principal->urlPublica(),
                    'texto_alternativo' => $principal->texto_alternativo,
                ];
            }),
            'imagenes' => $this->whenLoaded('imagenes', fn (): array => $this->imagenes->map(static function (Imagen $img): array {
                /** @var ProductoImagen $pivot */
                $pivot = $img->pivot;

                return [
                    'id' => $img->id,
                    'url' => $img->urlPublica(),
                    'texto_alternativo' => $img->texto_alternativo,
                    'es_principal' => $pivot->es_principal,
                    'orden_display' => $pivot->orden_display,
                ];
            })->values()->all()),
            'links' => [
                'self' => route('api.v1.catalogo.productos.show', ['producto' => $this->id]),
            ],
        ];
    }
}
