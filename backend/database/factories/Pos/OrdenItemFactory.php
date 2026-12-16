<?php

declare(strict_types=1);

namespace Database\Factories\Pos;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrdenItem> */
class OrdenItemFactory extends Factory
{
    protected $model = OrdenItem::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'orden_id' => Orden::factory(),
            'producto_id' => Producto::factory(),
            'menu_id' => null,
            'nombre_snapshot' => 'Producto Test',
            'cantidad' => 1,
            'precio_unitario_mxn' => '35.00',
            'tasa_iva_snapshot' => '0.0000',
            'estado' => EstadoOrdenItem::Activo,
            'notas' => null,
        ];
    }
}
