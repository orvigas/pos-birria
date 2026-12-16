<?php

declare(strict_types=1);

namespace Database\Factories\Catalogo;

use App\Modules\Catalogo\Models\Horario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Horario> */
class HorarioFactory extends Factory
{
    protected $model = Horario::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'nombre' => 'Horario '.fake()->unique()->words(2, true),
            'hora_inicio' => '08:00:00',
            'hora_fin' => '15:00:00',
            'activo' => true,
        ];
    }
}
