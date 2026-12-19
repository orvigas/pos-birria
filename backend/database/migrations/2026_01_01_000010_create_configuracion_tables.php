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
        DB::statement('CREATE SCHEMA IF NOT EXISTS configuracion');

        Schema::create('configuracion.secciones', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 80);
            $table->string('nombre', 120);
            $table->text('descripcion')->nullable();
            $table->integer('orden_display')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
            $table->timestampTz('eliminado_en')->nullable();
            $table->foreignId('creado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
            $table->foreignId('actualizado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
            $table->foreignId('eliminado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX ux_configuracion_secciones_codigo_activo ON configuracion.secciones (codigo) WHERE eliminado_en IS NULL');
        DB::statement('ALTER TABLE configuracion.secciones ADD CONSTRAINT chk_configuracion_secciones_orden CHECK (orden_display >= 0)');

        Schema::create('configuracion.parametros', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seccion_id')
                ->constrained('configuracion.secciones')
                ->restrictOnDelete();
            $table->string('llave', 120);
            $table->string('etiqueta', 150);
            $table->text('descripcion')->nullable();
            $table->string('tipo', 24)->default('string');
            $table->text('valor')->nullable();
            $table->text('valor_default')->nullable();
            $table->boolean('es_publico')->default(false);
            $table->boolean('requerido')->default(false);
            $table->integer('orden_display')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
            $table->timestampTz('eliminado_en')->nullable();
            $table->foreignId('creado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
            $table->foreignId('actualizado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
            $table->foreignId('eliminado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();

            $table->index(['seccion_id', 'orden_display'], 'idx_configuracion_parametros_seccion_orden');
        });

        DB::statement('CREATE UNIQUE INDEX ux_configuracion_parametros_llave_activo ON configuracion.parametros (llave) WHERE eliminado_en IS NULL');
        DB::statement("ALTER TABLE configuracion.parametros ADD CONSTRAINT chk_configuracion_parametros_tipo CHECK (tipo IN ('string','text','integer','decimal','boolean','email','phone','url','json'))");
        DB::statement('ALTER TABLE configuracion.parametros ADD CONSTRAINT chk_configuracion_parametros_orden CHECK (orden_display >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('configuracion.parametros');
        Schema::dropIfExists('configuracion.secciones');
    }
};
