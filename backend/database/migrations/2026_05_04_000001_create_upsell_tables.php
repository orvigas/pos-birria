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
        Schema::create('catalogo.reglas_upsell', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('producto_origen_id')->nullable()->constrained('catalogo.productos')->restrictOnDelete();
            $table->foreignId('categoria_origen_id')->nullable()->constrained('catalogo.categorias')->restrictOnDelete();
            $table->foreignId('producto_sugerido_id')->constrained('catalogo.productos')->restrictOnDelete();
            $table->string('mensaje_corto', 200);
            $table->smallInteger('prioridad')->default(10);
            $table->boolean('activo')->default(true);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
            $table->timestampTz('eliminado_en')->nullable();
            $table->foreignId('creado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
            $table->foreignId('actualizado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
            $table->foreignId('eliminado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE catalogo.reglas_upsell ADD CONSTRAINT chk_reglas_upsell_origen CHECK (num_nonnulls(producto_origen_id, categoria_origen_id) = 1)');

        Schema::create('catalogo.reglas_upsell_exclusiones', function (Blueprint $table): void {
            $table->foreignId('regla_id')->constrained('catalogo.reglas_upsell')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('catalogo.productos')->cascadeOnDelete();
            $table->primary(['regla_id', 'producto_id']);
        });

        Schema::create('pos.whatsapp_upsell_eventos', function (Blueprint $table): void {
            $table->id();
            $table->uuid('draft_uuid')->unique();
            $table->foreignId('regla_id')->constrained('catalogo.reglas_upsell')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('catalogo.productos')->restrictOnDelete();
            $table->decimal('precio_mxn', 12, 2);
            $table->string('respuesta', 12)->default('ofrecida');
            $table->foreignId('orden_id')->nullable()->constrained('pos.ordenes')->nullOnDelete();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->index('creado_en', 'idx_pos_wa_upsell_creado');
        });
        DB::statement("ALTER TABLE pos.whatsapp_upsell_eventos ADD CONSTRAINT chk_pos_wa_upsell_respuesta CHECK (respuesta IN ('ofrecida','aceptada','rechazada'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('pos.whatsapp_upsell_eventos');
        Schema::dropIfExists('catalogo.reglas_upsell_exclusiones');
        Schema::dropIfExists('catalogo.reglas_upsell');
    }
};
