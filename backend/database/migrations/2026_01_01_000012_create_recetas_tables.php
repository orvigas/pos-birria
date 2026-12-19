<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS recetas');

        // 1. Recetas (Categoría A: solo productos tipo='simple', validado en dominio)
        Schema::create('recetas.recetas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('producto_id');
            $table->decimal('rendimiento_porciones', 10, 4)->default(1);
            $table->boolean('activa')->default(true);
            $table->text('notas')->nullable();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
            $table->timestampTz('eliminado_en')->nullable();
            $table->unsignedBigInteger('creado_por_id')->nullable();
            $table->unsignedBigInteger('actualizado_por_id')->nullable();
            $table->unsignedBigInteger('eliminado_por_id')->nullable();

            $table->foreign('producto_id', 'rec_recetas_producto_fk')->references('id')->on('catalogo.productos')->restrictOnDelete();
            $table->foreign('creado_por_id', 'rec_recetas_creado_por_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
            $table->foreign('actualizado_por_id', 'rec_recetas_actualizado_por_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
            $table->foreign('eliminado_por_id', 'rec_recetas_eliminado_por_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE recetas.recetas ADD CONSTRAINT chk_rec_rendimiento CHECK (rendimiento_porciones > 0)');
        DB::statement('CREATE UNIQUE INDEX ux_rec_recetas_producto_activa ON recetas.recetas (producto_id) WHERE activa = true AND eliminado_en IS NULL');

        // 2. Ítems de receta (composición exacta en unidad base del insumo)
        Schema::create('recetas.receta_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('receta_id');
            $table->unsignedBigInteger('insumo_id');
            $table->decimal('cantidad_base', 12, 4);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->primary(['receta_id', 'insumo_id'], 'rec_receta_items_pk');
            $table->foreign('receta_id', 'rec_items_receta_fk')->references('id')->on('recetas.recetas')->cascadeOnDelete();
            $table->foreign('insumo_id', 'rec_items_insumo_fk')->references('id')->on('inventario.insumos')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE recetas.receta_items ADD CONSTRAINT chk_rec_items_cantidad CHECK (cantidad_base > 0)');

        // 3. Empaque condicional por producto y canal de venta (soporta precedencia en combos)
        Schema::create('recetas.receta_empaque_canal', function (Blueprint $table): void {
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('canal_venta_id');
            $table->unsignedBigInteger('insumo_id');
            $table->decimal('cantidad_base', 12, 4);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->primary(['producto_id', 'canal_venta_id', 'insumo_id'], 'rec_empaque_canal_pk');
            $table->foreign('producto_id', 'rec_empaque_producto_fk')->references('id')->on('catalogo.productos')->cascadeOnDelete();
            $table->foreign('canal_venta_id', 'rec_empaque_canal_fk')->references('id')->on('pos.canales_venta')->restrictOnDelete();
            $table->foreign('insumo_id', 'rec_empaque_insumo_fk')->references('id')->on('inventario.insumos')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE recetas.receta_empaque_canal ADD CONSTRAINT chk_rec_empaque_cantidad CHECK (cantidad_base > 0)');

        // 4. Delta de insumos por modificador (ej. Queso extra -> +40g queso)
        Schema::create('recetas.modificador_insumos', function (Blueprint $table): void {
            $table->unsignedBigInteger('modificador_id');
            $table->unsignedBigInteger('insumo_id');
            $table->decimal('cantidad_base', 12, 4);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->primary(['modificador_id', 'insumo_id'], 'rec_mod_insumos_pk');
            $table->foreign('modificador_id', 'rec_mod_modificador_fk')->references('id')->on('catalogo.modificadores')->cascadeOnDelete();
            $table->foreign('insumo_id', 'rec_mod_insumo_fk')->references('id')->on('inventario.insumos')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE recetas.modificador_insumos ADD CONSTRAINT chk_rec_mod_cantidad CHECK (cantidad_base > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('recetas.modificador_insumos');
        Schema::dropIfExists('recetas.receta_empaque_canal');
        Schema::dropIfExists('recetas.receta_items');
        Schema::dropIfExists('recetas.recetas');
    }
};
