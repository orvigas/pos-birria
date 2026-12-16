<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Resources;

use App\Modules\Pos\Models\CajaMovimiento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CajaMovimiento */
class CajaMovimientoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'turno_caja_id' => $this->turno_caja_id,
            'tipo' => $this->tipo->value,
            'concepto' => $this->concepto,
            'monto_mxn' => $this->monto_mxn,
            'usuario' => $this->relationLoaded('usuario') && $this->usuario !== null ? [
                'id' => $this->usuario->id,
                'nombre' => $this->usuario->nombre,
            ] : null,
            'creado_en' => $this->creado_en?->toIso8601String(),
        ];
    }
}
