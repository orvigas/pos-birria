<?php

declare(strict_types=1);

namespace Database\Factories\Seguridad;

use App\Modules\Seguridad\Models\Terminal;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Terminal> */
class TerminalFactory extends Factory
{
    protected $model = Terminal::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'codigo' => strtoupper(fake()->unique()->bothify('CAJA-TEST-####')),
            'nombre' => 'Caja '.fake()->numberBetween(1, 20),
            'activa' => true,
        ];
    }
}
