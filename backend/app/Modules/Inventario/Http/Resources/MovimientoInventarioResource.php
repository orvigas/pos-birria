<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Http\Resources;

use App\Modules\Inventario\Models\MovimientoInventario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MovimientoInventario */
class MovimientoInventarioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'insumo_id' => $this->insumo_id,
            'tipo' => $this->tipo->value,
            'cantidad' => $this->cantidad,
            'costo_unitario_mxn' => $this->costo_unitario_mxn,
            'correlation_id' => $this->correlation_id,
            'notas' => $this->notas,
            'usuario' => $this->whenLoaded('usuario', fn (): ?array => $this->usuario !== null ? [
                'id' => $this->usuario->id,
                'nombre' => $this->usuario->nombre,
            ] : null),
            'creado_en' => $this->creado_en->toIso8601String(),
            'links' => [
                'insumo' => route('api.v1.inventario.insumos.show', ['insumo' => $this->insumo_id]),
                'collection' => route('api.v1.inventario.insumos.movimientos.index', ['insumo' => $this->insumo_id]),
            ],
        ];
    }
}
