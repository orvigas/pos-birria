<?php

declare(strict_types=1);

namespace Database\Factories\Catalogo;

use App\Modules\Catalogo\Models\Categoria;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Categoria> */
class CategoriaFactory extends Factory
{
    protected $model = Categoria::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'nombre' => ucfirst(fake()->unique()->word()),
            'orden_display' => fake()->numberBetween(1, 50),
            'activo' => true,
        ];
    }
}
