<?php

declare(strict_types=1);

use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('catalogo.productos') || ! DB::table('catalogo.productos')->where('id', 17)->exists()) {
            return;
        }

        $now = now()->format('Y-m-d H:i:sP');

        // Actualiza únicamente el precio base de Molote de Birria (id=17) a $35.00;
        // su precio_extra_mxn en combos (Antojo Entre Semana y Tripleta Molotera) permanece en $0.00.
        DB::table('catalogo.productos')
            ->where('id', 17)
            ->update([
                'precio_base_mxn' => '35.00',
                'actualizado_en' => $now,
            ]);

        try {
            if (class_exists(CatalogoCacheVersion::class)) {
                CatalogoCacheVersion::bump();
            }
        } catch (Throwable) {
            // Redis/Cache puede no estar disponible en entornos sin servicio de caché
        }
    }

    public function down(): void
    {
        // Migración idempotente de ajuste de precio; no revierte datos operativos.
    }
};
