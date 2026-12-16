<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Pos\Models\Mesa;
use Illuminate\Database\Seeder;

/**
 * Seeder opcional (NO invocado desde DatabaseSeeder) con las 5 mesas
 * físicas de finanzas-birria.
 */
class MesasDemoSeeder extends Seeder
{
    public function run(): void
    {
        Mesa::withoutAuditing(static function (): void {
            for ($i = 1; $i <= 5; $i++) {
                $mesa = Mesa::withTrashed()->updateOrCreate(
                    ['codigo' => "MESA-0{$i}"],
                    ['nombre' => "Mesa {$i}", 'capacidad' => 4, 'activa' => true],
                );
                if ($mesa->trashed()) {
                    $mesa->restore();
                }
            }
        });
    }
}
