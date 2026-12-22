<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Fase 1 arranca con base limpia: solo catálogos mínimos de sistema
     * (roles, permisos, terminales, y posteriormente catálogos base de catálogo/POS).
     */
    public function run(): void
    {
        $this->call([
            SeguridadBaseSeeder::class,
            CatalogoBaseSeeder::class,
            PosBaseSeeder::class,
            ConfiguracionBaseSeeder::class,
            InventarioBaseSeeder::class,
            FinanzasBaseSeeder::class,
        ]);
    }
}
