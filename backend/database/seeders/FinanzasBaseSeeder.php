<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Finanzas\Models\GastoCategoria;
use App\Modules\Finanzas\Models\GastoTipo;
use App\Modules\Finanzas\Models\MermaMotivo;
use App\Modules\Finanzas\Models\Periodicidad;
use Illuminate\Database\Seeder;

class FinanzasBaseSeeder extends Seeder
{
    public function run(): void
    {
        MermaMotivo::withoutAuditing(static function (): void {
            foreach ([
                'Caducidad / descomposición',
                'Error en preparación',
                'Caída / derrame accidental',
                'Merma de cocción / recorte',
                'Otro',
            ] as $nombre) {
                $row = MermaMotivo::withTrashed()->firstOrCreate(['nombre' => $nombre]);
                if ($row->trashed()) {
                    $row->restore();
                }
            }
        });

        GastoCategoria::withoutAuditing(static function (): void {
            foreach ([
                'Renta y servicios',
                'Nómina y sueldos',
                'Gas y combustible',
                'Materia prima e insumos',
                'Empaque y limpieza',
                'Mantenimiento y equipo',
                'Publicidad y plataforma',
                'Otros',
            ] as $nombre) {
                $row = GastoCategoria::withTrashed()->firstOrCreate(['nombre' => $nombre]);
                if ($row->trashed()) {
                    $row->restore();
                }
            }
        });

        GastoTipo::withoutAuditing(static function (): void {
            foreach (['Fijo', 'Variable'] as $nombre) {
                $row = GastoTipo::withTrashed()->firstOrCreate(['nombre' => $nombre]);
                if ($row->trashed()) {
                    $row->restore();
                }
            }
        });

        Periodicidad::withoutAuditing(static function (): void {
            foreach ([
                ['nombre' => 'Único', 'dias_equivalentes' => null],
                ['nombre' => 'Diario', 'dias_equivalentes' => '1.00'],
                ['nombre' => 'Semanal', 'dias_equivalentes' => '7.00'],
                ['nombre' => 'Quincenal', 'dias_equivalentes' => '15.00'],
                ['nombre' => 'Mensual', 'dias_equivalentes' => '30.00'],
            ] as $p) {
                $row = Periodicidad::withTrashed()->firstOrCreate(
                    ['nombre' => $p['nombre']],
                    ['dias_equivalentes' => $p['dias_equivalentes']],
                );
                if ($row->trashed()) {
                    $row->restore();
                }
            }
        });
    }
}
