<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Resources;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Horario */
class HorarioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'hora_inicio' => $this->hora_inicio,
            'hora_fin' => $this->hora_fin,
            'activo' => $this->activo,
            'dias' => $this->relationLoaded('dias')
                ? $this->dias->map(static fn (HorarioDia $d): int => $d->dia_semana)->sort()->values()->all()
                : [],
        ];
    }
}
