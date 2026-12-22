<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Http\Resources;

use App\Modules\Inventario\Models\Insumo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Insumo */
class InsumoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var numeric-string $saldoActual */
        $saldoActual = $this->relationLoaded('saldo') && $this->saldo !== null
            ? (string) $this->saldo->cantidad_actual
            : '0.0000';
        /** @var numeric-string $stockMinimo */
        $stockMinimo = (string) $this->stock_minimo;

        return [
            'id' => $this->id,
            'categoria_id' => $this->categoria_id,
            'unidad_base_id' => $this->unidad_base_id,
            'nombre' => $this->nombre,
            'porcentaje_merma_estandar' => $this->porcentaje_merma_estandar,
            'costo_unitario_promedio_mxn' => $this->costo_unitario_promedio_mxn,
            'stock_minimo' => $this->stock_minimo,
            'saldo_actual' => $saldoActual,
            'stock_bajo' => bccomp($saldoActual, $stockMinimo, 4) <= 0,
            'activo' => $this->activo,
            'categoria' => $this->whenLoaded('categoria', fn (): ?array => $this->categoria !== null ? [
                'id' => $this->categoria->id,
                'nombre' => $this->categoria->nombre,
            ] : null),
            'unidad_base' => $this->whenLoaded('unidadBase', fn (): ?array => $this->unidadBase !== null ? [
                'id' => $this->unidadBase->id,
                'codigo' => $this->unidadBase->codigo,
                'nombre' => $this->unidadBase->nombre,
                'tipo' => $this->unidadBase->tipo->value,
            ] : null),
            'links' => [
                'self' => route('api.v1.inventario.insumos.show', ['insumo' => $this->id]),
                'collection' => route('api.v1.inventario.insumos.index'),
                'movimientos' => route('api.v1.inventario.insumos.movimientos.index', ['insumo' => $this->id]),
                'registrar_movimiento' => route('api.v1.inventario.insumos.movimientos.store', ['insumo' => $this->id]),
            ],
        ];
    }
}
