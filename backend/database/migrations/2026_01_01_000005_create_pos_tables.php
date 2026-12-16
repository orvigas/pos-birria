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
        DB::statement('CREATE SCHEMA IF NOT EXISTS pos');

        // --- Categoría A (Entidades Maestras con Soft Delete + Blameable) ---
        Schema::create('pos.canales_venta', function (Blueprint $table): void {
            $table->id();
            $table->text('codigo');
            $table->text('nombre');
            $table->boolean('requiere_mesa')->default(false);
            $table->boolean('activo')->default(true);
            $this->addAuditColumns($table, 'pos_canales_venta');
        });
        DB::statement('CREATE UNIQUE INDEX ux_pos_canales_venta_codigo_activo ON pos.canales_venta (codigo) WHERE eliminado_en IS NULL');

        Schema::create('pos.mesas', function (Blueprint $table): void {
            $table->id();
            $table->text('codigo');
            $table->text('nombre');
            $table->integer('capacidad')->nullable();
            $table->boolean('activa')->default(true);
            $this->addAuditColumns($table, 'pos_mesas');
        });
        DB::statement('CREATE UNIQUE INDEX ux_pos_mesas_codigo_activo ON pos.mesas (codigo) WHERE eliminado_en IS NULL');
        DB::statement('ALTER TABLE pos.mesas ADD CONSTRAINT chk_pos_mesas_capacidad CHECK (capacidad IS NULL OR capacidad > 0)');

        Schema::create('pos.metodos_pago', function (Blueprint $table): void {
            $table->id();
            $table->text('codigo');
            $table->text('nombre');
            $table->boolean('requiere_referencia')->default(false);
            $table->boolean('es_efectivo')->default(false);
            $table->boolean('activo')->default(true);
            $this->addAuditColumns($table, 'pos_metodos_pago');
        });
        DB::statement('CREATE UNIQUE INDEX ux_pos_metodos_pago_codigo_activo ON pos.metodos_pago (codigo) WHERE eliminado_en IS NULL');

        Schema::create('pos.motivos_cancelacion', function (Blueprint $table): void {
            $table->id();
            $table->text('nombre');
            $table->boolean('reingresa_stock_default')->default(false);
            $table->boolean('activo')->default(true);
            $this->addAuditColumns($table, 'pos_motivos_cancelacion');
        });
        DB::statement('CREATE UNIQUE INDEX ux_pos_motivos_cancelacion_nombre_activo ON pos.motivos_cancelacion (nombre) WHERE eliminado_en IS NULL');

        // --- Categoría B (Transaccionales / Ciclo de Vida sin Soft Delete) ---
        Schema::create('pos.estados_orden', function (Blueprint $table): void {
            $table->id();
            $table->text('codigo')->unique('pos_estados_orden_codigo_unique');
            $table->text('nombre');
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
        });

        Schema::create('pos.turnos_caja', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('terminal_id');
            $table->unsignedBigInteger('usuario_apertura_id');
            $table->unsignedBigInteger('usuario_cierre_id')->nullable();
            $table->unsignedBigInteger('horario_id');
            $table->decimal('fondo_inicial_mxn', 12, 2);
            $table->decimal('efectivo_contado_cierre_mxn', 12, 2)->nullable();
            $table->text('estado')->default('abierto');
            $table->timestampTz('abierto_en')->useCurrent();
            $table->timestampTz('cerrado_en')->nullable();
            $table->text('notas')->nullable();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->foreign('terminal_id', 'pos_turnos_caja_terminal_fk')->references('id')->on('seguridad.terminales')->restrictOnDelete();
            $table->foreign('usuario_apertura_id', 'pos_turnos_caja_usuario_apertura_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
            $table->foreign('usuario_cierre_id', 'pos_turnos_caja_usuario_cierre_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
            $table->foreign('horario_id', 'pos_turnos_caja_horario_fk')->references('id')->on('catalogo.horarios')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE pos.turnos_caja ADD CONSTRAINT chk_pos_turnos_caja_estado CHECK (estado IN ('abierto', 'cerrado', 'bloqueado'))");
        DB::statement('ALTER TABLE pos.turnos_caja ADD CONSTRAINT chk_pos_turnos_caja_fondo CHECK (fondo_inicial_mxn >= 0)');
        DB::statement('ALTER TABLE pos.turnos_caja ADD CONSTRAINT chk_pos_turnos_caja_cierre CHECK (efectivo_contado_cierre_mxn IS NULL OR efectivo_contado_cierre_mxn >= 0)');
        DB::statement("CREATE UNIQUE INDEX idx_pos_turno_terminal_abierto ON pos.turnos_caja (terminal_id) WHERE estado IN ('abierto', 'bloqueado')");

        Schema::create('pos.ordenes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('client_uuid')->unique('pos_ordenes_client_uuid_unique');
            $table->text('folio')->unique('pos_ordenes_folio_unique');
            $table->unsignedBigInteger('turno_caja_id');
            $table->unsignedBigInteger('usuario_id');
            $table->unsignedBigInteger('canal_venta_id');
            $table->unsignedBigInteger('mesa_id')->nullable();
            $table->text('referencia_cliente')->nullable();
            $table->unsignedBigInteger('estado_id');
            $table->decimal('subtotal_mxn', 12, 2)->default(0);
            $table->decimal('impuestos_mxn', 12, 2)->default(0);
            $table->decimal('descuento_mxn', 12, 2)->default(0);
            $table->decimal('total_mxn', 12, 2)->default(0);
            $table->text('notas')->nullable();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
            $table->timestampTz('cobrado_en')->nullable();

            $table->foreign('turno_caja_id', 'pos_ordenes_turno_fk')->references('id')->on('pos.turnos_caja')->restrictOnDelete();
            $table->foreign('usuario_id', 'pos_ordenes_usuario_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
            $table->foreign('canal_venta_id', 'pos_ordenes_canal_fk')->references('id')->on('pos.canales_venta')->restrictOnDelete();
            $table->foreign('mesa_id', 'pos_ordenes_mesa_fk')->references('id')->on('pos.mesas')->restrictOnDelete();
            $table->foreign('estado_id', 'pos_ordenes_estado_fk')->references('id')->on('pos.estados_orden')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE pos.ordenes ADD CONSTRAINT chk_pos_ordenes_montos CHECK (subtotal_mxn >= 0 AND impuestos_mxn >= 0 AND descuento_mxn >= 0 AND total_mxn >= 0)');

        Schema::create('pos.orden_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('orden_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('menu_id')->nullable();
            $table->text('nombre_snapshot');
            $table->integer('cantidad');
            $table->decimal('precio_unitario_mxn', 12, 2);
            $table->decimal('tasa_iva_snapshot', 5, 4)->default(0);
            $table->text('estado')->default('activo');
            $table->text('notas')->nullable();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->foreign('orden_id', 'pos_orden_items_orden_fk')->references('id')->on('pos.ordenes')->cascadeOnDelete();
            $table->foreign('producto_id', 'pos_orden_items_producto_fk')->references('id')->on('catalogo.productos')->restrictOnDelete();
            $table->foreign('menu_id', 'pos_orden_items_menu_fk')->references('id')->on('catalogo.menus')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE pos.orden_items ADD COLUMN subtotal_mxn NUMERIC(12,2) GENERATED ALWAYS AS (cantidad * precio_unitario_mxn) STORED');
        DB::statement('ALTER TABLE pos.orden_items ADD CONSTRAINT chk_pos_orden_items_cantidad CHECK (cantidad > 0)');
        DB::statement('ALTER TABLE pos.orden_items ADD CONSTRAINT chk_pos_orden_items_precio CHECK (precio_unitario_mxn >= 0)');
        DB::statement("ALTER TABLE pos.orden_items ADD CONSTRAINT chk_pos_orden_items_estado CHECK (estado IN ('activo', 'cancelado'))");

        Schema::create('pos.outbox_events', function (Blueprint $table): void {
            $table->id();
            $table->text('event_type');
            $table->unsignedBigInteger('aggregate_id');
            $table->text('correlation_id');
            $table->jsonb('payload');
            $table->timestampTz('procesado_en')->nullable();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
        });
        DB::statement('CREATE INDEX idx_pos_outbox_pendientes ON pos.outbox_events (creado_en) WHERE procesado_en IS NULL');

        // --- Categoría C (Ledgers / Hechos Inmutables Append-Only) ---
        Schema::create('pos.caja_movimientos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('turno_caja_id');
            $table->unsignedBigInteger('usuario_id');
            $table->text('tipo');
            $table->text('concepto');
            $table->decimal('monto_mxn', 12, 2);
            $table->timestampTz('creado_en')->useCurrent();

            $table->foreign('turno_caja_id', 'pos_caja_movimientos_turno_fk')->references('id')->on('pos.turnos_caja')->restrictOnDelete();
            $table->foreign('usuario_id', 'pos_caja_movimientos_usuario_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE pos.caja_movimientos ADD CONSTRAINT chk_pos_caja_movimientos_tipo CHECK (tipo IN ('entrada', 'retiro'))");
        DB::statement('ALTER TABLE pos.caja_movimientos ADD CONSTRAINT chk_pos_caja_movimientos_monto CHECK (monto_mxn > 0)');

        Schema::create('pos.orden_item_componentes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('orden_item_id');
            $table->unsignedBigInteger('componente_producto_id');
            $table->text('nombre_snapshot');
            $table->integer('cantidad');
            $table->decimal('precio_extra_total_mxn', 12, 2)->default(0);
            $table->timestampTz('creado_en')->useCurrent();

            $table->unique(['orden_item_id', 'componente_producto_id'], 'pos_oic_item_componente_unique');
            $table->foreign('orden_item_id', 'pos_oic_orden_item_fk')->references('id')->on('pos.orden_items')->cascadeOnDelete();
            $table->foreign('componente_producto_id', 'pos_oic_producto_fk')->references('id')->on('catalogo.productos')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE pos.orden_item_componentes ADD CONSTRAINT chk_pos_oic_cantidad CHECK (cantidad > 0)');
        DB::statement('ALTER TABLE pos.orden_item_componentes ADD CONSTRAINT chk_pos_oic_precio CHECK (precio_extra_total_mxn >= 0)');

        Schema::create('pos.orden_item_modificadores', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('orden_item_id');
            $table->unsignedBigInteger('modificador_id');
            $table->text('nombre_snapshot');
            $table->decimal('precio_extra_mxn', 12, 2)->default(0);
            $table->timestampTz('creado_en')->useCurrent();

            $table->foreign('orden_item_id', 'pos_oim_orden_item_fk')->references('id')->on('pos.orden_items')->cascadeOnDelete();
            $table->foreign('modificador_id', 'pos_oim_modificador_fk')->references('id')->on('catalogo.modificadores')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE pos.orden_item_modificadores ADD CONSTRAINT chk_pos_oim_precio CHECK (precio_extra_mxn >= 0)');

        Schema::create('pos.orden_pagos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('orden_id');
            $table->unsignedBigInteger('metodo_pago_id');
            $table->decimal('monto_mxn', 12, 2);
            $table->decimal('monto_recibido_mxn', 12, 2);
            $table->decimal('propina_mxn', 12, 2)->default(0);
            $table->text('referencia')->nullable();
            $table->unsignedBigInteger('usuario_id');
            $table->timestampTz('pagado_en')->useCurrent();

            $table->foreign('orden_id', 'pos_orden_pagos_orden_fk')->references('id')->on('pos.ordenes')->restrictOnDelete();
            $table->foreign('metodo_pago_id', 'pos_orden_pagos_metodo_fk')->references('id')->on('pos.metodos_pago')->restrictOnDelete();
            $table->foreign('usuario_id', 'pos_orden_pagos_usuario_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE pos.orden_pagos ADD COLUMN cambio_mxn NUMERIC(12,2) GENERATED ALWAYS AS (monto_recibido_mxn - monto_mxn) STORED');
        DB::statement('ALTER TABLE pos.orden_pagos ADD CONSTRAINT chk_pos_orden_pagos_montos CHECK (monto_mxn > 0 AND monto_recibido_mxn >= monto_mxn AND propina_mxn >= 0)');

        Schema::create('pos.orden_cancelaciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('orden_id')->unique('pos_orden_cancelaciones_orden_unique');
            $table->unsignedBigInteger('motivo_id');
            $table->unsignedBigInteger('solicitado_por_id');
            $table->unsignedBigInteger('autorizado_por_id');
            $table->boolean('reingresa_stock')->default(false);
            $table->text('detalle')->nullable();
            $table->timestampTz('cancelado_en')->useCurrent();

            $table->foreign('orden_id', 'pos_oc_orden_fk')->references('id')->on('pos.ordenes')->restrictOnDelete();
            $table->foreign('motivo_id', 'pos_oc_motivo_fk')->references('id')->on('pos.motivos_cancelacion')->restrictOnDelete();
            $table->foreign('solicitado_por_id', 'pos_oc_solicitado_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
            $table->foreign('autorizado_por_id', 'pos_oc_autorizado_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        });

        Schema::create('pos.orden_item_cancelaciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('orden_item_id')->unique('pos_orden_item_cancelaciones_item_unique');
            $table->unsignedBigInteger('motivo_id');
            $table->unsignedBigInteger('solicitado_por_id');
            $table->unsignedBigInteger('autorizado_por_id');
            $table->boolean('reingresa_stock')->default(false);
            $table->text('detalle')->nullable();
            $table->timestampTz('cancelado_en')->useCurrent();

            $table->foreign('orden_item_id', 'pos_oicanc_item_fk')->references('id')->on('pos.orden_items')->restrictOnDelete();
            $table->foreign('motivo_id', 'pos_oicanc_motivo_fk')->references('id')->on('pos.motivos_cancelacion')->restrictOnDelete();
            $table->foreign('solicitado_por_id', 'pos_oicanc_solicitado_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
            $table->foreign('autorizado_por_id', 'pos_oicanc_autorizado_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos.orden_item_cancelaciones');
        Schema::dropIfExists('pos.orden_cancelaciones');
        Schema::dropIfExists('pos.orden_pagos');
        Schema::dropIfExists('pos.orden_item_modificadores');
        Schema::dropIfExists('pos.orden_item_componentes');
        Schema::dropIfExists('pos.caja_movimientos');
        Schema::dropIfExists('pos.outbox_events');
        Schema::dropIfExists('pos.orden_items');
        Schema::dropIfExists('pos.ordenes');
        Schema::dropIfExists('pos.turnos_caja');
        Schema::dropIfExists('pos.estados_orden');
        Schema::dropIfExists('pos.motivos_cancelacion');
        Schema::dropIfExists('pos.metodos_pago');
        Schema::dropIfExists('pos.mesas');
        Schema::dropIfExists('pos.canales_venta');
    }

    private function addAuditColumns(Blueprint $table, string $slug): void
    {
        $table->timestampTz('creado_en')->useCurrent();
        $table->timestampTz('actualizado_en')->useCurrent();
        $table->timestampTz('eliminado_en')->nullable();
        $table->unsignedBigInteger('creado_por_id')->nullable();
        $table->unsignedBigInteger('actualizado_por_id')->nullable();
        $table->unsignedBigInteger('eliminado_por_id')->nullable();

        $table->foreign('creado_por_id', "{$slug}_creado_por_fk")->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        $table->foreign('actualizado_por_id', "{$slug}_actualizado_por_fk")->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        $table->foreign('eliminado_por_id', "{$slug}_eliminado_por_fk")->references('id')->on('seguridad.usuarios')->restrictOnDelete();
    }
};
