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
            // 1. Renombrar Molote de Queso (id=12) a Molote de Queso Oaxaca y asegurar precio $30.00
            DB::table('catalogo.productos')
                ->where('id', 12)
                ->update([
                    'nombre' => 'Molote de Queso Oaxaca',
                    'precio_base_mxn' => '30.00',
                    'actualizado_en' => $now,
                ]);

            // 2. Asegurar precios oficiales de los 9 molotes sencillos ($30.00) y Molote Combinado ($35.00)
            DB::table('catalogo.productos')
                ->whereIn('id', [10, 11, 12, 13, 16, 17, 32, 33, 34])
                ->update([
                    'precio_base_mxn' => '30.00',
                    'actualizado_en' => $now,
                ]);

            DB::table('catalogo.productos')
                ->where('id', 18)
                ->update([
                    'precio_base_mxn' => '35.00',
                    'actualizado_en' => $now,
                ]);

            // 3. Soft-delete de sabores obsoletos (id=14 Rajas con Queso, id=15 Requesón) sin DELETE físico
            DB::table('catalogo.productos')
                ->whereIn('id', [14, 15])
                ->update([
                    'activo' => false,
                    'eliminado_en' => DB::raw('COALESCE(eliminado_en, CURRENT_TIMESTAMP)'),
                    'actualizado_en' => $now,
                ]);

            // 4. Desvincular id=14 y id=15 de tablas pivote del catálogo
            foreach ([
                'catalogo.menu_productos',
                'catalogo.producto_modificadores',
                'catalogo.combo_grupo_opciones',
                'catalogo.producto_categorias',
                'catalogo.producto_imagenes',
            ] as $tablaPivote) {
                if (Schema::hasTable($tablaPivote)) {
                    DB::table($tablaPivote)->whereIn('producto_id', [14, 15])->delete();
                }
            }

            // 5. En combos id=25 y id=26, asegurar Molote Combinado (id=18) con precio_extra_mxn = '5.00'
            if (Schema::hasTable('catalogo.combo_grupos') && Schema::hasTable('catalogo.combo_grupo_opciones')) {
                $gruposMolotes = DB::table('catalogo.combo_grupos')
                    ->whereIn('combo_producto_id', [25, 26])
                    ->where('nombre', 'like', '%Molote%')
                    ->pluck('id');

                if ($gruposMolotes->isNotEmpty()) {
                    DB::table('catalogo.combo_grupo_opciones')
                        ->whereIn('combo_grupo_id', $gruposMolotes->all())
                        ->where('producto_id', 18)
                        ->update([
                            'precio_extra_mxn' => '5.00',
                            'activo' => true,
                            'actualizado_en' => $now,
                        ]);

                    if (DB::table('catalogo.productos')->where('id', 18)->exists()) {
                        foreach ($gruposMolotes as $grupoId) {
                            $existeOpcion = DB::table('catalogo.combo_grupo_opciones')
                                ->where('combo_grupo_id', $grupoId)
                                ->where('producto_id', 18)
                                ->exists();

                            if (! $existeOpcion) {
                                DB::table('catalogo.combo_grupo_opciones')->insert([
                                    'combo_grupo_id' => $grupoId,
                                    'producto_id' => 18,
                                    'precio_extra_mxn' => '5.00',
                                    'activo' => true,
                                    'creado_en' => $now,
                                    'actualizado_en' => $now,
                                ]);
                            }
                        }
                    }
                }

                // 6. Explicitar agua fresca de 1/2 litro (500 ml) en Antojo Entre Semana (id=25)
                DB::table('catalogo.combo_grupos')
                    ->where('combo_producto_id', 25)
                    ->where('nombre', 'Elige 1 Bebida')
                    ->update([
                        'nombre' => 'Elige 1 Bebida (Agua fresca 1/2 litro)',
                        'actualizado_en' => $now,
                    ]);
            }

            DB::table('catalogo.productos')
                ->where('id', 25)
                ->update([
                    'descripcion' => 'Elige 2 molotes artesanales de tu sabor favorito más 1 agua fresca de 1/2 litro (500 ml).',
                    'actualizado_en' => $now,
                ]);

            // 7. Sinónimo idempotente 'molote de queso' -> producto_id = 12
            if (
                Schema::hasTable('catalogo.producto_sinonimos')
                && DB::table('catalogo.productos')->where('id', 12)->exists()
            ) {
                $existeSinonimo = DB::table('catalogo.producto_sinonimos')
                    ->where('sinonimo', 'molote de queso')
                    ->whereNull('eliminado_en')
                    ->exists();

                if (! $existeSinonimo) {
                    DB::table('catalogo.producto_sinonimos')->insert([
                        'producto_id' => 12,
                        'sinonimo' => 'molote de queso',
                        'creado_en' => $now,
                        'actualizado_en' => $now,
                    ]);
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
