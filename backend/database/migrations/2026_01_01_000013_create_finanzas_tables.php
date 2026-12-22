<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS finanzas');

        // Categoría A: catálogos con soft delete + blameable + índice único parcial
        DB::statement(<<<'SQL'
            CREATE TABLE finanzas.merma_motivos (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nombre TEXT NOT NULL,
                creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                eliminado_en TIMESTAMPTZ,
                creado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                actualizado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                eliminado_por_id BIGINT REFERENCES seguridad.usuarios(id)
            )
        SQL);
        DB::statement('CREATE UNIQUE INDEX merma_motivos_nombre_active_uq ON finanzas.merma_motivos (nombre) WHERE eliminado_en IS NULL');

        // Categoría B: registro de merma (inmutable/transaccional)
        DB::statement(<<<'SQL'
            CREATE TABLE finanzas.mermas (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                turno_caja_id BIGINT REFERENCES pos.turnos_caja(id),
                motivo_id BIGINT NOT NULL REFERENCES finanzas.merma_motivos(id),
                costo_total_mxn NUMERIC(12,2) NOT NULL CHECK (costo_total_mxn >= 0),
                usuario_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
                notas TEXT,
                creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
        SQL);
        DB::statement('CREATE INDEX mermas_creado_en_idx ON finanzas.mermas (creado_en DESC, id DESC)');

        // Puente 1:1 merma de insumo (sin FKs anulables dispersas)
        DB::statement(<<<'SQL'
            CREATE TABLE finanzas.merma_insumos (
                merma_id BIGINT PRIMARY KEY REFERENCES finanzas.mermas(id) ON DELETE CASCADE,
                insumo_id BIGINT NOT NULL REFERENCES inventario.insumos(id),
                cantidad NUMERIC(12,4) NOT NULL CHECK (cantidad > 0),
                unidad_id BIGINT NOT NULL REFERENCES inventario.unidades_medida(id),
                creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
        SQL);

        // Puente 1:1 merma de producto preparado (solo simple en dominio)
        DB::statement(<<<'SQL'
            CREATE TABLE finanzas.merma_productos (
                merma_id BIGINT PRIMARY KEY REFERENCES finanzas.mermas(id) ON DELETE CASCADE,
                producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id),
                cantidad INTEGER NOT NULL CHECK (cantidad > 0),
                creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
        SQL);

        // Categoría A: catálogos de gastos
        DB::statement(<<<'SQL'
            CREATE TABLE finanzas.gasto_categorias (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nombre TEXT NOT NULL,
                creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                eliminado_en TIMESTAMPTZ,
                creado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                actualizado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                eliminado_por_id BIGINT REFERENCES seguridad.usuarios(id)
            )
        SQL);
        DB::statement('CREATE UNIQUE INDEX gasto_categorias_nombre_active_uq ON finanzas.gasto_categorias (nombre) WHERE eliminado_en IS NULL');

        DB::statement(<<<'SQL'
            CREATE TABLE finanzas.gasto_tipos (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nombre TEXT NOT NULL,
                creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                eliminado_en TIMESTAMPTZ,
                creado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                actualizado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                eliminado_por_id BIGINT REFERENCES seguridad.usuarios(id)
            )
        SQL);
        DB::statement('CREATE UNIQUE INDEX gasto_tipos_nombre_active_uq ON finanzas.gasto_tipos (nombre) WHERE eliminado_en IS NULL');

        DB::statement(<<<'SQL'
            CREATE TABLE finanzas.periodicidades (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nombre TEXT NOT NULL,
                dias_equivalentes NUMERIC(6,2),
                creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                eliminado_en TIMESTAMPTZ,
                creado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                actualizado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                eliminado_por_id BIGINT REFERENCES seguridad.usuarios(id)
            )
        SQL);
        DB::statement('CREATE UNIQUE INDEX periodicidades_nombre_active_uq ON finanzas.periodicidades (nombre) WHERE eliminado_en IS NULL');

        // Categoría A: gastos operativos (con Soft Delete + Blameable para correcciones auditadas)
        DB::statement(<<<'SQL'
            CREATE TABLE finanzas.gastos (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                fecha DATE NOT NULL,
                concepto TEXT NOT NULL,
                categoria_id BIGINT NOT NULL REFERENCES finanzas.gasto_categorias(id),
                tipo_gasto_id BIGINT NOT NULL REFERENCES finanzas.gasto_tipos(id),
                periodicidad_id BIGINT NOT NULL REFERENCES finanzas.periodicidades(id),
                metodo_pago_id BIGINT NOT NULL REFERENCES pos.metodos_pago(id),
                monto_mxn NUMERIC(12,2) NOT NULL CHECK (monto_mxn > 0),
                usuario_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
                notas TEXT,
                creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                eliminado_en TIMESTAMPTZ,
                creado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                actualizado_por_id BIGINT REFERENCES seguridad.usuarios(id),
                eliminado_por_id BIGINT REFERENCES seguridad.usuarios(id)
            )
        SQL);
        DB::statement('CREATE INDEX gastos_fecha_idx ON finanzas.gastos (fecha DESC, id DESC) WHERE eliminado_en IS NULL');

        // Puente 1:1 gasto cubierto desde efectivo de caja
        DB::statement(<<<'SQL'
            CREATE TABLE finanzas.gasto_caja_movimientos (
                gasto_id BIGINT PRIMARY KEY REFERENCES finanzas.gastos(id) ON DELETE CASCADE,
                caja_movimiento_id BIGINT NOT NULL UNIQUE REFERENCES pos.caja_movimientos(id) ON DELETE RESTRICT,
                creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS finanzas CASCADE');
    }
};
