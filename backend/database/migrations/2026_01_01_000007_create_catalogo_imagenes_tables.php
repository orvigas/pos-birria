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
        // 1. Orden visual de menús para la landing pública
        Schema::table('catalogo.menus', function (Blueprint $table): void {
            $table->integer('orden_display')->default(0);
        });
        DB::statement('ALTER TABLE catalogo.menus ADD CONSTRAINT chk_catalogo_menus_orden CHECK (orden_display >= 0)');

        // 2. Entidad maestra de imágenes (Categoría A: Soft Delete + Blameable)
        Schema::create('catalogo.imagenes', function (Blueprint $table): void {
            $table->id();
            $table->text('disco')->default('public');
            $table->text('ruta');
            $table->text('nombre_original')->nullable();
            $table->text('mime_type');
            $table->integer('tamano_bytes');
            $table->integer('ancho_px')->nullable();
            $table->integer('alto_px')->nullable();
            $table->text('texto_alternativo')->nullable();
            $table->char('hash_sha256', 64)->nullable();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
            $table->timestampTz('eliminado_en')->nullable();
            $table->unsignedBigInteger('creado_por_id')->nullable();
            $table->unsignedBigInteger('actualizado_por_id')->nullable();
            $table->unsignedBigInteger('eliminado_por_id')->nullable();

            $table->foreign('creado_por_id', 'catalogo_imagenes_creado_por_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
            $table->foreign('actualizado_por_id', 'catalogo_imagenes_actualizado_por_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
            $table->foreign('eliminado_por_id', 'catalogo_imagenes_eliminado_por_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE catalogo.imagenes ADD CONSTRAINT chk_catalogo_imagenes_disco CHECK (disco IN ('public', 'r2'))");
        DB::statement("ALTER TABLE catalogo.imagenes ADD CONSTRAINT chk_catalogo_imagenes_mime CHECK (mime_type IN ('image/jpeg', 'image/png', 'image/webp', 'image/avif'))");
        DB::statement('ALTER TABLE catalogo.imagenes ADD CONSTRAINT chk_catalogo_imagenes_tamano CHECK (tamano_bytes > 0)');
        DB::statement('ALTER TABLE catalogo.imagenes ADD CONSTRAINT chk_catalogo_imagenes_ancho CHECK (ancho_px IS NULL OR ancho_px > 0)');
        DB::statement('ALTER TABLE catalogo.imagenes ADD CONSTRAINT chk_catalogo_imagenes_alto CHECK (alto_px IS NULL OR alto_px > 0)');
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_imagenes_disco_ruta_activo ON catalogo.imagenes (disco, ruta) WHERE eliminado_en IS NULL');

        // 3. Tabla puente 5FN producto <-> imagen (con imagen principal única por producto)
        Schema::create('catalogo.producto_imagenes', function (Blueprint $table): void {
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('imagen_id');
            $table->boolean('es_principal')->default(false);
            $table->integer('orden_display')->default(0);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->primary(['producto_id', 'imagen_id'], 'catalogo_producto_imagenes_pk');
            $table->foreign('producto_id', 'catalogo_producto_imagenes_producto_fk')->references('id')->on('catalogo.productos')->cascadeOnDelete();
            $table->foreign('imagen_id', 'catalogo_producto_imagenes_imagen_fk')->references('id')->on('catalogo.imagenes')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE catalogo.producto_imagenes ADD CONSTRAINT chk_catalogo_producto_imagenes_orden CHECK (orden_display >= 0)');
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_producto_imagenes_principal ON catalogo.producto_imagenes (producto_id) WHERE es_principal = true');
        DB::statement('CREATE INDEX idx_catalogo_producto_imagenes_galeria ON catalogo.producto_imagenes (producto_id, es_principal DESC, orden_display ASC)');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo.producto_imagenes');
        Schema::dropIfExists('catalogo.imagenes');
        DB::statement('ALTER TABLE catalogo.menus DROP CONSTRAINT IF EXISTS chk_catalogo_menus_orden');
        Schema::table('catalogo.menus', function (Blueprint $table): void {
            $table->dropColumn('orden_display');
        });
    }
};
