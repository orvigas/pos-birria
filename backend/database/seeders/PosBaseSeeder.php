<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\MotivoCancelacion;
use Illuminate\Database\Seeder;

class PosBaseSeeder extends Seeder
{
    public function run(): void
    {
        CanalVenta::withoutAuditing(static function (): void {
            foreach ([
                ['codigo' => 'MESA', 'nombre' => 'Mesa', 'requiere_mesa' => true],
                ['codigo' => 'PARA_LLEVAR', 'nombre' => 'Para llevar', 'requiere_mesa' => false],
                ['codigo' => 'WHATSAPP', 'nombre' => 'WhatsApp', 'requiere_mesa' => false],
            ] as $canal) {
                $record = CanalVenta::withTrashed()->updateOrCreate(
                    ['codigo' => $canal['codigo']],
                    ['nombre' => $canal['nombre'], 'requiere_mesa' => $canal['requiere_mesa'], 'activo' => true],
                );
                if ($record->trashed()) {
                    $record->restore();
                }
            }

            foreach ([
                ['codigo' => 'EFECTIVO', 'nombre' => 'Efectivo', 'requiere_referencia' => false, 'es_efectivo' => true],
                ['codigo' => 'TARJETA', 'nombre' => 'Tarjeta', 'requiere_referencia' => true, 'es_efectivo' => false],
                ['codigo' => 'TRANSFERENCIA', 'nombre' => 'Transferencia', 'requiere_referencia' => true, 'es_efectivo' => false],
            ] as $metodo) {
                $record = MetodoPago::withTrashed()->updateOrCreate(
                    ['codigo' => $metodo['codigo']],
                    [
                        'nombre' => $metodo['nombre'],
                        'requiere_referencia' => $metodo['requiere_referencia'],
                        'es_efectivo' => $metodo['es_efectivo'],
                        'activo' => true,
                    ],
                );
                if ($record->trashed()) {
                    $record->restore();
                }
            }

            foreach ([
                ['codigo' => 'ABIERTA', 'nombre' => 'Abierta'],
                ['codigo' => 'PENDIENTE_PAGO', 'nombre' => 'Pendiente de pago'],
                ['codigo' => 'EN_COCINA', 'nombre' => 'En cocina'],
                ['codigo' => 'COBRADA', 'nombre' => 'Cobrada'],
                ['codigo' => 'CANCELADA', 'nombre' => 'Cancelada'],
            ] as $estado) {
                EstadoOrden::query()->updateOrCreate(
                    ['codigo' => $estado['codigo']],
                    ['nombre' => $estado['nombre']],
                );
            }

            foreach ([
                ['nombre' => 'Error de captura', 'reingresa_stock_default' => true],
                ['nombre' => 'Cliente canceló antes de preparar', 'reingresa_stock_default' => true],
                ['nombre' => 'Producto ya preparado / devuelto', 'reingresa_stock_default' => false],
            ] as $motivo) {
                $record = MotivoCancelacion::withTrashed()->updateOrCreate(
                    ['nombre' => $motivo['nombre']],
                    ['reingresa_stock_default' => $motivo['reingresa_stock_default'], 'activo' => true],
                );
                if ($record->trashed()) {
                    $record->restore();
                }
            }
        });
    }
}
