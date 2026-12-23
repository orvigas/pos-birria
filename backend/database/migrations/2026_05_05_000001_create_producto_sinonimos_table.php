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
        Schema::create('catalogo.producto_sinonimos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('producto_id')->constrained('catalogo.productos')->restrictOnDelete();
            $table->string('sinonimo', 80);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
            $table->timestampTz('eliminado_en')->nullable();
            $table->foreignId('creado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
            $table->foreignId('actualizado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
            $table->foreignId('eliminado_por_id')->nullable()->constrained('seguridad.usuarios')->restrictOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_sinonimo_activo ON catalogo.producto_sinonimos (sinonimo) WHERE eliminado_en IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo.producto_sinonimos');
    }
};
