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
        Schema::table('pos.ordenes', function (Blueprint $table): void {
            $table->string('estado_operativo', 24)->default('en_cocina');
            $table->timestampTz('expira_en')->nullable();
        });

        // Backfill seguro para órdenes existentes según su estado financiero
        DB::statement("
            UPDATE pos.ordenes o
            SET estado_operativo = CASE e.codigo
                WHEN 'COBRADA' THEN 'entregada'
                WHEN 'CANCELADA' THEN 'cancelada'
                WHEN 'PENDIENTE_PAGO' THEN 'pendiente_validacion'
                ELSE 'en_cocina'
            END
            FROM pos.estados_orden e
            WHERE o.estado_id = e.id
        ");

        DB::statement("ALTER TABLE pos.ordenes ADD CONSTRAINT chk_pos_ordenes_estado_operativo CHECK (estado_operativo IN ('pendiente_validacion','en_cocina','lista','en_reparto','entregada','cancelada'))");
        DB::statement('CREATE INDEX idx_pos_ordenes_pendiente_expira ON pos.ordenes (expira_en) WHERE expira_en IS NOT NULL');
        DB::statement("CREATE INDEX idx_pos_ordenes_operativo_activo ON pos.ordenes (turno_caja_id, estado_operativo) WHERE estado_operativo NOT IN ('entregada', 'cancelada')");

        Schema::table('pos.orden_contacto_whatsapp', function (Blueprint $table): void {
            $table->text('direccion_entrega')->nullable();
            $table->string('referencias_domicilio', 240)->nullable();
            $table->text('maps_url')->nullable();
            $table->decimal('distancia_km', 6, 2)->nullable();
        });

        DB::statement('ALTER TABLE pos.orden_contacto_whatsapp DROP CONSTRAINT IF EXISTS chk_pos_contacto_wa_entrega');
        DB::statement("ALTER TABLE pos.orden_contacto_whatsapp ADD CONSTRAINT chk_pos_contacto_wa_entrega CHECK (tipo_entrega IN ('RECOGER','DOMICILIO','COMER_AQUI'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE pos.orden_contacto_whatsapp SET tipo_entrega = 'RECOGER' WHERE tipo_entrega = 'COMER_AQUI'");
        DB::statement('ALTER TABLE pos.orden_contacto_whatsapp DROP CONSTRAINT IF EXISTS chk_pos_contacto_wa_entrega');
        DB::statement("ALTER TABLE pos.orden_contacto_whatsapp ADD CONSTRAINT chk_pos_contacto_wa_entrega CHECK (tipo_entrega IN ('RECOGER','DOMICILIO'))");

        Schema::table('pos.orden_contacto_whatsapp', function (Blueprint $table): void {
            $table->dropColumn([
                'direccion_entrega',
                'referencias_domicilio',
                'maps_url',
                'distancia_km',
            ]);
        });

        DB::statement('DROP INDEX IF EXISTS pos.idx_pos_ordenes_operativo_activo');
        DB::statement('DROP INDEX IF EXISTS pos.idx_pos_ordenes_pendiente_expira');
        DB::statement('ALTER TABLE pos.ordenes DROP CONSTRAINT IF EXISTS chk_pos_ordenes_estado_operativo');

        Schema::table('pos.ordenes', function (Blueprint $table): void {
            $table->dropColumn(['estado_operativo', 'expira_en']);
        });
    }
};
