<?php

declare(strict_types=1);

namespace Database\Factories\Seguridad;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<Usuario> */
class UsuarioFactory extends Factory
{
    protected $model = Usuario::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'nombre' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password_hash' => 'password123',
            'pin_hash' => null,
            'activo' => true,
        ];
    }

    public function conPin(string $pin = '1234'): static
    {
        return $this->state(fn (): array => [
            'pin_hash' => Hash::make($pin),
        ]);
    }

    public function inactivo(): static
    {
        return $this->state(fn (): array => [
            'activo' => false,
        ]);
    }
}
