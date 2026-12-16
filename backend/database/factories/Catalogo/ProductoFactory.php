<?php

declare(strict_types=1);

namespace Database\Factories\Catalogo;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Producto> */
class ProductoFactory extends Factory
{
    protected $model = Producto::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'sku' => strtoupper(fake()->unique()->bothify('PRD-####')),
            'codigo_barras' => null,
            'nombre' => ucfirst(fake()->unique()->words(3, true)),
            'descripcion' => null,
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => fake()->randomFloat(2, 15, 250),
            'tasa_iva' => '0.0000',
            'activo' => true,
        ];
    }

    public function combo(): static
    {
        return $this->state(fn (): array => [
            'tipo' => TipoProducto::Combo,
        ]);
    }

    public function especial(): static
    {
        return $this->state(fn (): array => [
            'tipo' => TipoProducto::Especial,
            'precio_base_mxn' => '0.00',
        ]);
    }
}
