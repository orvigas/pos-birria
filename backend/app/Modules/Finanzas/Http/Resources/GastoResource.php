<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Http\Resources;

use App\Modules\Finanzas\Models\Gasto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Gasto */
class GastoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $bridge = $this->relationLoaded('cajaMovimientoBridge') ? $this->cajaMovimientoBridge : null;

        return [
            'id' => $this->id,
            'fecha' => $this->fecha->toDateString(),
            'concepto' => $this->concepto,
            'categoria_id' => $this->categoria_id,
            'tipo_gasto_id' => $this->tipo_gasto_id,
            'periodicidad_id' => $this->periodicidad_id,
            'metodo_pago_id' => $this->metodo_pago_id,
            'monto_mxn' => (string) $this->monto_mxn,
            'notas' => $this->notas,
            'pagado_de_caja' => $bridge !== null,
            'caja_movimiento_id' => $bridge?->caja_movimiento_id,
            'categoria' => $this->whenLoaded('categoria', fn (): ?array => $this->categoria !== null ? [
                'id' => $this->categoria->id,
                'nombre' => $this->categoria->nombre,
            ] : null),
            'tipo_gasto' => $this->whenLoaded('tipoGasto', fn (): ?array => $this->tipoGasto !== null ? [
                'id' => $this->tipoGasto->id,
                'nombre' => $this->tipoGasto->nombre,
            ] : null),
            'periodicidad' => $this->whenLoaded('periodicidad', fn (): ?array => $this->periodicidad !== null ? [
                'id' => $this->periodicidad->id,
                'nombre' => $this->periodicidad->nombre,
                'dias_equivalentes' => $this->periodicidad->dias_equivalentes,
            ] : null),
            'metodo_pago' => $this->whenLoaded('metodoPago', fn (): ?array => $this->metodoPago !== null ? [
                'id' => $this->metodoPago->id,
                'codigo' => $this->metodoPago->codigo,
                'nombre' => $this->metodoPago->nombre,
            ] : null),
            'usuario' => $this->whenLoaded('usuario', fn (): ?array => $this->usuario !== null ? [
                'id' => $this->usuario->id,
                'nombre' => $this->usuario->nombre,
            ] : null),
            'creado_en' => $this->creado_en->toIso8601String(),
            'links' => [
                'self' => route('api.v1.finanzas.gastos.show', ['gasto' => $this->id]),
                'collection' => route('api.v1.finanzas.gastos.index'),
            ],
        ];
    }
}
