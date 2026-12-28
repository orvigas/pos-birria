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
        if (! Schema::hasTable('catalogo.productos') || ! DB::table('catalogo.productos')->exists()) {
            return;
        }

        $now = now()->format('Y-m-d H:i:sP');

        DB::transaction(function () use ($now): void {
            // 1. Combo #25 (Antojo Entre Semana): cobrar +$8.00 extra por Refresco (#21),
            // manteniendo $0.00 en Agua Fresca 1/2 Litro (#19) y Café de Olla (#22).
            if (Schema::hasTable('catalogo.combo_grupos') && Schema::hasTable('catalogo.combo_grupo_opciones')) {
                $gruposBebida = DB::table('catalogo.combo_grupos')
                    ->where('combo_producto_id', 25)
                    ->where('nombre', 'ilike', '%bebida%')
                    ->pluck('id');

                if ($gruposBebida->isNotEmpty()) {
                    $actualizadas = DB::table('catalogo.combo_grupo_opciones')
                        ->whereIn('combo_grupo_id', $gruposBebida->all())
                        ->where('producto_id', 21)
                        ->update([
                            'precio_extra_mxn' => '8.00',
                            'actualizado_en' => $now,
                        ]);

                    if ($actualizadas > 0) {
                        // Tocar actualizado_en del producto padre para que delta sync (?since=)
                        // de terminales PWA offline-first propague el nuevo precio extra inmediatamente.
                        DB::table('catalogo.productos')
                            ->where('id', 25)
                            ->update(['actualizado_en' => $now]);
                    }
                }
            }

            // 2. Reglas de Upselling (prioridad 5 < 10) para Dúo Birriero (#24) y Tripleta Molotera (#26)
            // sugiriendo Agua Fresca 1 Litro (#20). WhatsAppUpsellService ya excluye automáticamente
            // cuando la categoría Bebidas del sugerido está presente en el carrito.
            if (Schema::hasTable('catalogo.reglas_upsell')) {
                $reglas = [
                    [
                        'producto_origen_id' => 24,
                        'producto_sugerido_id' => 20,
                        'prioridad' => 5,
                        'activo' => true,
                        'mensaje_corto' => '¿Acompañas tu Dúo Birriero con 1 litro de agua fresca bien fría por $45?',
                    ],
                    [
                        'producto_origen_id' => 26,
                        'producto_sugerido_id' => 20,
                        'prioridad' => 5,
                        'activo' => true,
                        'mensaje_corto' => '¿Le sumamos 1 litro de agua fresca recién hecha a tu Tripleta por $45?',
                    ],
                ];

                foreach ($reglas as $regla) {
                    $origenExiste = DB::table('catalogo.productos')
                        ->where('id', $regla['producto_origen_id'])
                        ->exists();
                    $sugeridoExiste = DB::table('catalogo.productos')
                        ->where('id', $regla['producto_sugerido_id'])
                        ->exists();

                    if (! $origenExiste || ! $sugeridoExiste) {
                        continue;
                    }

                    $existeRegla = DB::table('catalogo.reglas_upsell')
                        ->where('producto_origen_id', $regla['producto_origen_id'])
                        ->where('producto_sugerido_id', $regla['producto_sugerido_id'])
                        ->exists();

                    if (! $existeRegla) {
                        DB::table('catalogo.reglas_upsell')->insert([
                            'producto_origen_id' => $regla['producto_origen_id'],
                            'categoria_origen_id' => null,
                            'producto_sugerido_id' => $regla['producto_sugerido_id'],
                            'mensaje_corto' => $regla['mensaje_corto'],
                            'prioridad' => $regla['prioridad'],
                            'activo' => $regla['activo'],
                            'creado_en' => $now,
                            'actualizado_en' => $now,
                        ]);
                    }
                }
            }
        });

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
        // Migración idempotente de sincronización de catálogo; no revierte datos operativos.
    }
};
