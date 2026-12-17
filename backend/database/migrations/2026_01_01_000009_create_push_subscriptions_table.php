<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seguridad.push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')
                ->constrained('seguridad.usuarios')
                ->cascadeOnDelete();
            $table->foreignId('terminal_id')
                ->nullable()
                ->constrained('seguridad.terminales')
                ->nullOnDelete();
            $table->string('endpoint', 512)->unique();
            $table->string('p256dh', 255);
            $table->string('auth', 255);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->index(['usuario_id', 'terminal_id'], 'idx_push_subscriptions_usuario_terminal');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seguridad.push_subscriptions');
    }
};
