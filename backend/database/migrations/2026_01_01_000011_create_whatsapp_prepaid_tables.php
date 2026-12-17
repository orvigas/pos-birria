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
        Schema::create('pos.orden_contacto_whatsapp', function (Blueprint $table): void {
            $table->foreignId('orden_id')
                ->primary()
                ->constrained('pos.ordenes')
                ->cascadeOnDelete();
            $table->string('wa_id', 40);
            $table->string('nombre_perfil', 120)->nullable();
            $table->string('tipo_entrega', 20);
            $table->string('referencia_pago_esperada', 40);
            $table->integer('tiempo_estimado_min')->nullable();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
        });

        DB::statement("ALTER TABLE pos.orden_contacto_whatsapp ADD CONSTRAINT chk_pos_contacto_wa_entrega CHECK (tipo_entrega IN ('RECOGER','DOMICILIO'))");
        DB::statement('ALTER TABLE pos.orden_contacto_whatsapp ADD CONSTRAINT chk_pos_contacto_wa_tiempo CHECK (tiempo_estimado_min IS NULL OR tiempo_estimado_min > 0)');

        Schema::create('pos.orden_comprobantes_pago', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('orden_id')
                ->constrained('pos.ordenes')
                ->cascadeOnDelete();
            $table->string('disco', 20)->default('local');
            $table->string('ruta', 255);
            $table->string('mime_type', 80);
            $table->integer('tamano_bytes');
            $table->char('hash_sha256', 64);
            $table->string('wa_media_id', 120)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('validado_por_id')
                ->nullable()
                ->constrained('seguridad.usuarios')
                ->restrictOnDelete();
            $table->timestampTz('validado_en')->nullable();
            $table->text('motivo_rechazo')->nullable();
            $table->timestampTz('creado_en')->useCurrent();

            $table->index('hash_sha256', 'idx_pos_comprobantes_hash');
            $table->index(['orden_id', 'estado'], 'idx_pos_comprobantes_orden_estado');
        });

        DB::statement("ALTER TABLE pos.orden_comprobantes_pago ADD CONSTRAINT chk_pos_comprobantes_disco CHECK (disco IN ('local','s3'))");
        DB::statement("ALTER TABLE pos.orden_comprobantes_pago ADD CONSTRAINT chk_pos_comprobantes_mime CHECK (mime_type IN ('image/jpeg','image/png','image/webp','application/pdf'))");
        DB::statement('ALTER TABLE pos.orden_comprobantes_pago ADD CONSTRAINT chk_pos_comprobantes_tamano CHECK (tamano_bytes > 0)');
        DB::statement("ALTER TABLE pos.orden_comprobantes_pago ADD CONSTRAINT chk_pos_comprobantes_estado CHECK (estado IN ('pendiente','aprobado','rechazado'))");
        DB::statement("CREATE UNIQUE INDEX ux_pos_comprobante_aprobado_orden ON pos.orden_comprobantes_pago (orden_id) WHERE estado = 'aprobado'");
    }

    public function down(): void
    {
        Schema::dropIfExists('pos.orden_comprobantes_pago');
        Schema::dropIfExists('pos.orden_contacto_whatsapp');
    }
};
