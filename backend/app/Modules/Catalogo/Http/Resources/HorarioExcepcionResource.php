<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Resources;

use App\Modules\Catalogo\Models\HorarioExcepcion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HorarioExcepcion */
class HorarioExcepcionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fecha' => $this->fecha->toDateString(),
            'tipo' => $this->tipo,
            'hora_inicio' => $this->hora_inicio !== null ? substr($this->hora_inicio, 0, 5) : null,
            'hora_fin' => $this->hora_fin !== null ? substr($this->hora_fin, 0, 5) : null,
            'motivo_interno' => $this->motivo_interno,
            'mensaje_publico' => $this->mensaje_publico,
            'activo' => $this->activo,
            'creado_en' => $this->creado_en->toIso8601String(),
            'actualizado_en' => $this->actualizado_en->toIso8601String(),
        ];
    }
}
