<?php

declare(strict_types=1);

namespace Database\Factories\Pos;

use App\Modules\Pos\Models\Mesa;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Mesa> */
class MesaFactory extends Factory
{
    protected $model = Mesa::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $num = fake()->unique()->numberBetween(1, 999);

        return [
            'codigo' => "MESA-{$num}",
            'nombre' => "Mesa {$num}",
            'capacidad' => 4,
            'activa' => true,
        ];
    }
}
