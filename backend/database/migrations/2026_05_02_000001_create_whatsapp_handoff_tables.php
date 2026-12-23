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
        Schema::create('pos.whatsapp_conversaciones', function (Blueprint $table): void {
            $table->id();
            $table->string('wa_id', 40);
            $table->string('nombre_perfil', 120)->nullable();
            $table->foreignId('turno_caja_id')
                ->nullable()
                ->constrained('pos.turnos_caja')
                ->restrictOnDelete();
            $table->foreignId('orden_id')
                ->nullable()
                ->constrained('pos.ordenes')
                ->nullOnDelete();
            $table->string('estado', 24)->default('abierta_handoff');
            $table->string('motivo_handoff', 32);
            $table->smallInteger('prioridad')->default(1);
            $table->text('resumen_contexto')->nullable();
            $table->foreignId('asignado_a_id')
                ->nullable()
                ->constrained('seguridad.usuarios')
                ->restrictOnDelete();
            $table->timestampTz('ultimo_mensaje_entrante_en')->useCurrent();
            $table->timestampTz('derivado_en')->useCurrent();
            $table->timestampTz('atendido_en')->nullable();
            $table->timestampTz('resuelto_en')->nullable();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
        });

        DB::statement("ALTER TABLE pos.whatsapp_conversaciones ADD CONSTRAINT chk_pos_wa_conv_estado CHECK (estado IN ('abierta_handoff','en_atencion','resuelta'))");
        DB::statement("ALTER TABLE pos.whatsapp_conversaciones ADD CONSTRAINT chk_pos_wa_conv_motivo CHECK (motivo_handoff IN ('solicitud_cliente','queja_reclamo','no_entendido_repetido','pago_problema','manual'))");
        DB::statement('ALTER TABLE pos.whatsapp_conversaciones ADD CONSTRAINT chk_pos_wa_conv_prioridad CHECK (prioridad IN (1, 2))');
        DB::statement("CREATE UNIQUE INDEX ux_pos_wa_conv_activa_wa_id ON pos.whatsapp_conversaciones (wa_id) WHERE estado IN ('abierta_handoff', 'en_atencion')");
        DB::statement('CREATE INDEX idx_pos_wa_conv_estado_prio ON pos.whatsapp_conversaciones (estado, prioridad DESC, ultimo_mensaje_entrante_en DESC)');

        Schema::create('pos.whatsapp_mensajes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversacion_id')
                ->constrained('pos.whatsapp_conversaciones')
                ->cascadeOnDelete();
            $table->string('direccion', 20);
            $table->string('tipo', 20)->default('text');
            $table->string('wamid', 120)->nullable();
            $table->foreignId('usuario_id')
                ->nullable()
                ->constrained('seguridad.usuarios')
                ->restrictOnDelete();
            $table->text('contenido');
            $table->timestampTz('creado_en')->useCurrent();

            $table->index(['conversacion_id', 'creado_en'], 'idx_pos_wa_msg_conv_creado');
        });

        DB::statement("ALTER TABLE pos.whatsapp_mensajes ADD CONSTRAINT chk_pos_wa_msg_direccion CHECK (direccion IN ('entrante','saliente_bot','saliente_humano'))");
        DB::statement("ALTER TABLE pos.whatsapp_mensajes ADD CONSTRAINT chk_pos_wa_msg_tipo CHECK (tipo IN ('text','interactive','location','media','system'))");
        DB::statement('CREATE UNIQUE INDEX ux_pos_wa_msg_wamid ON pos.whatsapp_mensajes (wamid) WHERE wamid IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('pos.whatsapp_mensajes');
        Schema::dropIfExists('pos.whatsapp_conversaciones');
    }
};
