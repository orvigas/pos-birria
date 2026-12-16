<?php

declare(strict_types=1);

namespace Database\Factories\Catalogo;

use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ComboGrupo> */
class ComboGrupoFactory extends Factory
{
    protected $model = ComboGrupo::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'combo_producto_id' => Producto::factory()->combo(),
            'nombre' => 'Grupo '.fake()->unique()->word(),
            'cantidad_requerida' => 1,
            'orden_display' => 1,
        ];
    }
}
