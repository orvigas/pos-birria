<?php

declare(strict_types=1);

namespace Database\Factories\Catalogo;

use App\Modules\Catalogo\Models\Modificador;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Modificador> */
class ModificadorFactory extends Factory
{
    protected $model = Modificador::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'nombre' => ucfirst(fake()->unique()->words(2, true)),
            'precio_extra_mxn' => '5.00',
            'activo' => true,
        ];
    }
}
