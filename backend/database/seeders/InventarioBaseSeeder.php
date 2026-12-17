<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Inventario\Enums\TipoUnidadMedida;
use App\Modules\Inventario\Models\ConversionGlobal;
use App\Modules\Inventario\Models\InsumoCategoria;
use App\Modules\Inventario\Models\UnidadMedida;
use Illuminate\Database\Seeder;

class InventarioBaseSeeder extends Seeder
{
    public function run(): void
    {
        InsumoCategoria::withoutAuditing(static function (): void {
            foreach (['Ingrediente', 'Topping', 'Aditivo', 'Embalaje', 'Bebida'] as $nombre) {
                $cat = InsumoCategoria::withTrashed()->firstOrCreate(['nombre' => $nombre]);
                if ($cat->trashed()) {
                    $cat->restore();
                }
            }

            $unidades = [];
            foreach ([
                ['codigo' => 'g', 'nombre' => 'Gramo', 'tipo' => TipoUnidadMedida::Masa],
                ['codigo' => 'kg', 'nombre' => 'Kilogramo', 'tipo' => TipoUnidadMedida::Masa],
                ['codigo' => 'ml', 'nombre' => 'Mililitro', 'tipo' => TipoUnidadMedida::Volumen],
                ['codigo' => 'L', 'nombre' => 'Litro', 'tipo' => TipoUnidadMedida::Volumen],
                ['codigo' => 'pza', 'nombre' => 'Pieza', 'tipo' => TipoUnidadMedida::Pieza],
            ] as $u) {
                $record = UnidadMedida::withTrashed()->updateOrCreate(
                    ['codigo' => $u['codigo']],
                    ['nombre' => $u['nombre'], 'tipo' => $u['tipo']],
                );
                if ($record->trashed()) {
                    $record->restore();
                }
                $unidades[$u['codigo']] = $record;
            }

            foreach ([
                ['kg', 'g', '1000.000000'],
                ['g', 'kg', '0.001000'],
                ['L', 'ml', '1000.000000'],
                ['ml', 'L', '0.001000'],
            ] as [$origen, $destino, $factor]) {
                ConversionGlobal::query()->updateOrCreate(
                    [
                        'unidad_origen_id' => $unidades[$origen]->id,
                        'unidad_destino_id' => $unidades[$destino]->id,
                    ],
                    ['factor' => $factor],
                );
            }
        });
    }
}
