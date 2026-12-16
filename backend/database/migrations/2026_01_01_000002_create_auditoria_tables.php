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
        DB::statement('CREATE SCHEMA IF NOT EXISTS auditoria');

        Schema::create('auditoria.audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->text('correlation_id');
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->text('rol_snapshot')->nullable();
            $table->text('modulo');
            $table->text('accion');
            $table->text('paso');
            $table->text('estado');
            $table->jsonb('payload')->default(DB::raw("'{}'::jsonb"));
            $table->ipAddress('ip_address')->nullable();
            $table->timestampTz('creado_en')->useCurrent();

            $table->foreign('usuario_id', 'auditoria_audit_logs_usuario_id_fk')
                ->references('id')
                ->on('seguridad.usuarios')
                ->nullOnDelete();
        });

        DB::statement("ALTER TABLE auditoria.audit_logs ADD CONSTRAINT chk_audit_logs_estado CHECK (estado IN ('ok', 'error', 'denegado'))");
        DB::statement('CREATE INDEX idx_audit_correlation ON auditoria.audit_logs (correlation_id)');
        DB::statement('CREATE INDEX idx_audit_modulo_fecha ON auditoria.audit_logs (modulo, creado_en DESC)');
        DB::statement('CREATE INDEX idx_audit_usuario ON auditoria.audit_logs (usuario_id, creado_en DESC)');
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria.audit_logs');
    }
};
