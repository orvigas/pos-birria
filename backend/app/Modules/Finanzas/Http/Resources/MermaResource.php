<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Http\Resources;

use App\Modules\Finanzas\Models\Merma;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Merma */
class MermaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $insumoDet = $this->relationLoaded('insumoDetalle') ? $this->insumoDetalle : null;
        $productoDet = $this->relationLoaded('productoDetalle') ? $this->productoDetalle : null;

        return [
            'id' => $this->id,
            'tipo_origen' => $insumoDet !== null ? 'insumo' : 'producto',
            'turno_caja_id' => $this->turno_caja_id,
            'motivo_id' => $this->motivo_id,
            'motivo' => $this->whenLoaded('motivo', fn (): ?array => $this->motivo !== null ? [
                'id' => $this->motivo->id,
                'nombre' => $this->motivo->nombre,
            ] : null),
            'costo_total_mxn' => (string) $this->costo_total_mxn,
            'notas' => $this->notas,
            'usuario' => $this->whenLoaded('usuario', fn (): ?array => $this->usuario !== null ? [
                'id' => $this->usuario->id,
                'nombre' => $this->usuario->nombre,
            ] : null),
            'insumo' => $insumoDet !== null ? [
                'insumo_id' => $insumoDet->insumo_id,
                'nombre' => $insumoDet->insumo?->nombre,
                'cantidad' => (string) $insumoDet->cantidad,
                'unidad_id' => $insumoDet->unidad_id,
                'unidad_codigo' => $insumoDet->unidad?->codigo,
            ] : null,
            'producto' => $productoDet !== null ? [
                'producto_id' => $productoDet->producto_id,
                'nombre' => $productoDet->producto?->nombre,
                'cantidad' => $productoDet->cantidad,
            ] : null,
            'creado_en' => $this->creado_en->toIso8601String(),
            'links' => [
                'self' => route('api.v1.finanzas.mermas.show', ['merma' => $this->id]),
                'collection' => route('api.v1.finanzas.mermas.index'),
            ],
        ];
    }
}
