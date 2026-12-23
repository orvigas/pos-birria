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
        Schema::table('catalogo.productos', function (Blueprint $table): void {
            $table->boolean('agotado_hoy')->default(false);
            $table->timestampTz('agotado_en')->nullable();
        });

        DB::statement('CREATE INDEX idx_catalogo_productos_agotado ON catalogo.productos (id) WHERE agotado_hoy = true');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS catalogo.idx_catalogo_productos_agotado');

        Schema::table('catalogo.productos', function (Blueprint $table): void {
            $table->dropColumn(['agotado_hoy', 'agotado_en']);
        });
    }
};
