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
        DB::statement('CREATE SCHEMA IF NOT EXISTS inventario');

        // 1. Categorías de insumo (Categoría A: Soft Delete + Blameable)
        Schema::create('inventario.insumo_categorias', function (Blueprint $table): void {
            $table->id();
            $table->text('nombre');
            $this->addAuditColumns($table, 'inv_insumo_categorias');
        });
        DB::statement('CREATE UNIQUE INDEX ux_inv_insumo_categorias_nombre_activo ON inventario.insumo_categorias (nombre) WHERE eliminado_en IS NULL');

        // 2. Unidades de medida (Categoría A)
        Schema::create('inventario.unidades_medida', function (Blueprint $table): void {
            $table->id();
            $table->text('codigo');
            $table->text('nombre');
            $table->text('tipo');
            $this->addAuditColumns($table, 'inv_unidades_medida');
        });
        DB::statement("ALTER TABLE inventario.unidades_medida ADD CONSTRAINT chk_inv_unidades_tipo CHECK (tipo IN ('masa', 'volumen', 'pieza'))");
        DB::statement('CREATE UNIQUE INDEX ux_inv_unidades_codigo_activo ON inventario.unidades_medida (codigo) WHERE eliminado_en IS NULL');

        // 3. Conversiones globales SI
        Schema::create('inventario.conversiones_globales', function (Blueprint $table): void {
            $table->unsignedBigInteger('unidad_origen_id');
            $table->unsignedBigInteger('unidad_destino_id');
            $table->decimal('factor', 14, 6);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->primary(['unidad_origen_id', 'unidad_destino_id'], 'inv_conversiones_pk');
            $table->foreign('unidad_origen_id', 'inv_conv_origen_fk')->references('id')->on('inventario.unidades_medida')->restrictOnDelete();
            $table->foreign('unidad_destino_id', 'inv_conv_destino_fk')->references('id')->on('inventario.unidades_medida')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE inventario.conversiones_globales ADD CONSTRAINT chk_inv_conv_factor CHECK (factor > 0)');

        // 4. Insumos / Materias primas (Categoría A)
        Schema::create('inventario.insumos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('categoria_id');
            $table->unsignedBigInteger('unidad_base_id');
            $table->text('nombre');
            $table->decimal('porcentaje_merma_estandar', 5, 2)->default(0);
            $table->decimal('costo_unitario_promedio_mxn', 12, 4)->default(0);
            $table->decimal('stock_minimo', 12, 4)->default(0);
            $table->boolean('activo')->default(true);
            $this->addAuditColumns($table, 'inv_insumos');

            $table->foreign('categoria_id', 'inv_insumos_cat_fk')->references('id')->on('inventario.insumo_categorias')->restrictOnDelete();
            $table->foreign('unidad_base_id', 'inv_insumos_unidad_fk')->references('id')->on('inventario.unidades_medida')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE inventario.insumos ADD CONSTRAINT chk_inv_insumos_merma CHECK (porcentaje_merma_estandar >= 0 AND porcentaje_merma_estandar <= 99.99)');
        DB::statement('ALTER TABLE inventario.insumos ADD CONSTRAINT chk_inv_insumos_costo CHECK (costo_unitario_promedio_mxn >= 0)');
        DB::statement('ALTER TABLE inventario.insumos ADD CONSTRAINT chk_inv_insumos_stock_min CHECK (stock_minimo >= 0)');
        DB::statement('CREATE UNIQUE INDEX ux_inv_insumos_nombre_activo ON inventario.insumos (nombre) WHERE eliminado_en IS NULL');

        // 5. Presentaciones de compra por insumo (Categoría A)
        Schema::create('inventario.insumo_presentaciones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('insumo_id');
            $table->text('nombre');
            $table->unsignedBigInteger('unidad_id');
            $table->decimal('factor_a_unidad_base', 14, 6);
            $this->addAuditColumns($table, 'inv_insumo_pres');

            $table->foreign('insumo_id', 'inv_pres_insumo_fk')->references('id')->on('inventario.insumos')->cascadeOnDelete();
            $table->foreign('unidad_id', 'inv_pres_unidad_fk')->references('id')->on('inventario.unidades_medida')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE inventario.insumo_presentaciones ADD CONSTRAINT chk_inv_pres_factor CHECK (factor_a_unidad_base > 0)');
        DB::statement('CREATE UNIQUE INDEX ux_inv_pres_insumo_nombre_activo ON inventario.insumo_presentaciones (insumo_id, nombre) WHERE eliminado_en IS NULL');

        // 6. Proveedores (Categoría A)
        Schema::create('inventario.proveedores', function (Blueprint $table): void {
            $table->id();
            $table->text('nombre');
            $table->text('telefono')->nullable();
            $table->boolean('activo')->default(true);
            $this->addAuditColumns($table, 'inv_proveedores');
        });
        DB::statement('CREATE UNIQUE INDEX ux_inv_proveedores_nombre_activo ON inventario.proveedores (nombre) WHERE eliminado_en IS NULL');

        // 7. Relación Insumo-Proveedor
        Schema::create('inventario.insumo_proveedores', function (Blueprint $table): void {
            $table->unsignedBigInteger('insumo_id');
            $table->unsignedBigInteger('proveedor_id');
            $table->decimal('ultimo_costo_mxn', 12, 4);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->primary(['insumo_id', 'proveedor_id'], 'inv_insumo_proveedores_pk');
            $table->foreign('insumo_id', 'inv_ip_insumo_fk')->references('id')->on('inventario.insumos')->cascadeOnDelete();
            $table->foreign('proveedor_id', 'inv_ip_proveedor_fk')->references('id')->on('inventario.proveedores')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE inventario.insumo_proveedores ADD CONSTRAINT chk_inv_ip_costo CHECK (ultimo_costo_mxn >= 0)');

        // 8. Saldos actuales (proyección transaccional 1:1 con insumo)
        Schema::create('inventario.saldos', function (Blueprint $table): void {
            $table->unsignedBigInteger('insumo_id')->primary();
            $table->decimal('cantidad_actual', 14, 4)->default(0);
            $table->timestampTz('actualizado_en')->useCurrent();

            $table->foreign('insumo_id', 'inv_saldos_insumo_fk')->references('id')->on('inventario.insumos')->cascadeOnDelete();
        });

        // 9. Ledger inmutable de movimientos (Categoría C Append-Only)
        Schema::create('inventario.movimientos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('insumo_id');
            $table->text('tipo');
            $table->decimal('cantidad', 14, 4);
            $table->decimal('costo_unitario_mxn', 12, 4)->default(0);
            $table->text('correlation_id');
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->text('notas')->nullable();
            $table->timestampTz('creado_en')->useCurrent();

            $table->foreign('insumo_id', 'inv_mov_insumo_fk')->references('id')->on('inventario.insumos')->restrictOnDelete();
            $table->foreign('usuario_id', 'inv_mov_usuario_fk')->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE inventario.movimientos ADD CONSTRAINT chk_inv_mov_tipo CHECK (tipo IN ('entrada_compra', 'salida_venta_pos', 'reverso_cancelacion_pos', 'salida_merma', 'ajuste'))");
        DB::statement('ALTER TABLE inventario.movimientos ADD CONSTRAINT chk_inv_mov_cantidad CHECK (cantidad <> 0)');
        DB::statement('CREATE INDEX idx_inv_mov_insumo_fecha ON inventario.movimientos (insumo_id, creado_en DESC)');

        // 10. Puente idempotente con POS (Outbox Fase 2)
        Schema::create('inventario.movimiento_origen_pos', function (Blueprint $table): void {
            $table->unsignedBigInteger('movimiento_id')->primary();
            $table->unsignedBigInteger('orden_item_id');
            $table->unsignedBigInteger('insumo_id');
            $table->text('tipo_operacion')->default('venta');
            $table->timestampTz('creado_en')->useCurrent();

            $table->unique(['orden_item_id', 'insumo_id', 'tipo_operacion'], 'inv_mop_idempotencia_unique');
            $table->foreign('movimiento_id', 'inv_mop_mov_fk')->references('id')->on('inventario.movimientos')->cascadeOnDelete();
            $table->foreign('orden_item_id', 'inv_mop_item_fk')->references('id')->on('pos.orden_items')->restrictOnDelete();
            $table->foreign('insumo_id', 'inv_mop_insumo_fk')->references('id')->on('inventario.insumos')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE inventario.movimiento_origen_pos ADD CONSTRAINT chk_inv_mop_tipo CHECK (tipo_operacion IN ('venta', 'reverso_cancelacion'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario.movimiento_origen_pos');
        Schema::dropIfExists('inventario.movimientos');
        Schema::dropIfExists('inventario.saldos');
        Schema::dropIfExists('inventario.insumo_proveedores');
        Schema::dropIfExists('inventario.proveedores');
        Schema::dropIfExists('inventario.insumo_presentaciones');
        Schema::dropIfExists('inventario.insumos');
        Schema::dropIfExists('inventario.conversiones_globales');
        Schema::dropIfExists('inventario.unidades_medida');
        Schema::dropIfExists('inventario.insumo_categorias');
    }

    private function addAuditColumns(Blueprint $table, string $fkPrefix): void
    {
        $table->timestampTz('creado_en')->useCurrent();
        $table->timestampTz('actualizado_en')->useCurrent();
        $table->timestampTz('eliminado_en')->nullable();
        $table->unsignedBigInteger('creado_por_id')->nullable();
        $table->unsignedBigInteger('actualizado_por_id')->nullable();
        $table->unsignedBigInteger('eliminado_por_id')->nullable();

        $table->foreign('creado_por_id', "{$fkPrefix}_creado_por_fk")->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        $table->foreign('actualizado_por_id', "{$fkPrefix}_actualizado_por_fk")->references('id')->on('seguridad.usuarios')->restrictOnDelete();
        $table->foreign('eliminado_por_id', "{$fkPrefix}_eliminado_por_fk")->references('id')->on('seguridad.usuarios')->restrictOnDelete();
    }
};
