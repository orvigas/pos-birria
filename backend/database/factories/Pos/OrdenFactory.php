<?php

declare(strict_types=1);

namespace Database\Factories\Pos;

use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Orden> */
class OrdenFactory extends Factory
{
    protected $model = Orden::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'BM-'.strtoupper(Str::random(10)),
            'turno_caja_id' => TurnoCaja::factory(),
            'usuario_id' => Usuario::factory(),
            'canal_venta_id' => fn (): int => (int) CanalVenta::query()->firstOrCreate(
                ['codigo' => 'PARA_LLEVAR'],
                ['nombre' => 'Para llevar', 'requiere_mesa' => false, 'activo' => true],
            )->getKey(),
            'mesa_id' => null,
            'referencia_cliente' => null,
            'estado_id' => fn (): int => (int) EstadoOrden::query()->firstOrCreate(
                ['codigo' => 'ABIERTA'],
                ['nombre' => 'Abierta'],
            )->getKey(),
            'subtotal_mxn' => '0.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '0.00',
            'notas' => null,
            'cobrado_en' => null,
        ];
    }
}
