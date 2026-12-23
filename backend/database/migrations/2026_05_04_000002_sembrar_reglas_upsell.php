<?php

declare(strict_types=1);

use Database\Seeders\ReglasUpsellSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * TKT-042: producción no ejecuta BirriaCatalogoSeeder, así que las reglas iniciales
 * llegan como datos. Sin catálogo previo no hace nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ReglasUpsellSeeder::class)->setContainer(app())->__invoke();
    }

    // Sin reversa: las reglas pueden haberse editado después
    public function down(): void {}
};
