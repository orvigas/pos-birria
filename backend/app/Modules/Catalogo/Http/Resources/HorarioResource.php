<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Resources;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Services\ResolverMenuVigenteService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Horario */
class HorarioResource extends JsonResource
{
    public function __construct(mixed $resource)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $esVigente = app(ResolverMenuVigenteService::class)->esHorarioVigenteAhora($this->resource);

        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'hora_inicio' => $this->hora_inicio,
            'hora_fin' => $this->hora_fin,
            'activo' => $this->activo,
            'es_vigente_ahora' => $esVigente,
            'dias' => $this->relationLoaded('dias')
                ? $this->dias->map(static fn (HorarioDia $d): int => $d->dia_semana)->sort()->values()->all()
                : [],
            'menu_ids' => $this->relationLoaded('menus')
                ? $this->menus->map(static fn (Menu $m): int => $m->id)->sort()->values()->all()
                : [],
        ];
    }
}
