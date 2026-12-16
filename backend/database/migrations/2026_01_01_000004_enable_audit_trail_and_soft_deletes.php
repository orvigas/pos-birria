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
        // --- 1. Categoría A (Entidades Maestras): timestamps + soft delete + blameable ---
        $this->addBlameableAndSoftDelete('seguridad.usuarios', addCreated: false, addUpdated: false);
        $this->addBlameableAndSoftDelete('seguridad.terminales', addCreated: false, addUpdated: true);
        $this->addBlameableAndSoftDelete('catalogo.productos', addCreated: false, addUpdated: false);
        $this->addBlameableAndSoftDelete('catalogo.categorias', addCreated: true, addUpdated: true);
        $this->addBlameableAndSoftDelete('catalogo.menus', addCreated: true, addUpdated: true);
        $this->addBlameableAndSoftDelete('catalogo.horarios', addCreated: true, addUpdated: true);
        $this->addBlameableAndSoftDelete('catalogo.modificadores', addCreated: true, addUpdated: true);

        // --- 2. Índices únicos parciales (WHERE eliminado_en IS NULL) ---
        DB::statement('ALTER TABLE seguridad.usuarios DROP CONSTRAINT IF EXISTS seguridad_usuarios_email_unique');
        DB::statement('CREATE UNIQUE INDEX ux_seguridad_usuarios_email_activo ON seguridad.usuarios (email) WHERE eliminado_en IS NULL');

        DB::statement('ALTER TABLE seguridad.terminales DROP CONSTRAINT IF EXISTS seguridad_terminales_codigo_unique');
        DB::statement('CREATE UNIQUE INDEX ux_seguridad_terminales_codigo_activo ON seguridad.terminales (codigo) WHERE eliminado_en IS NULL');

        DB::statement('ALTER TABLE catalogo.productos DROP CONSTRAINT IF EXISTS catalogo_productos_sku_unique');
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_productos_sku_activo ON catalogo.productos (sku) WHERE sku IS NOT NULL AND eliminado_en IS NULL');

        DB::statement('ALTER TABLE catalogo.productos DROP CONSTRAINT IF EXISTS catalogo_productos_codigo_barras_unique');
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_productos_codigo_barras_activo ON catalogo.productos (codigo_barras) WHERE codigo_barras IS NOT NULL AND eliminado_en IS NULL');

        DB::statement('ALTER TABLE catalogo.productos DROP CONSTRAINT IF EXISTS catalogo_productos_nombre_unique');
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_productos_nombre_activo ON catalogo.productos (nombre) WHERE eliminado_en IS NULL');

        DB::statement('ALTER TABLE catalogo.categorias DROP CONSTRAINT IF EXISTS catalogo_categorias_nombre_unique');
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_categorias_nombre_activo ON catalogo.categorias (nombre) WHERE eliminado_en IS NULL');

        DB::statement('ALTER TABLE catalogo.menus DROP CONSTRAINT IF EXISTS catalogo_menus_nombre_unique');
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_menus_nombre_activo ON catalogo.menus (nombre) WHERE eliminado_en IS NULL');

        DB::statement('ALTER TABLE catalogo.horarios DROP CONSTRAINT IF EXISTS catalogo_horarios_nombre_unique');
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_horarios_nombre_activo ON catalogo.horarios (nombre) WHERE eliminado_en IS NULL');

        DB::statement('ALTER TABLE catalogo.modificadores DROP CONSTRAINT IF EXISTS catalogo_modificadores_nombre_unique');
        DB::statement('CREATE UNIQUE INDEX ux_catalogo_modificadores_nombre_activo ON catalogo.modificadores (nombre) WHERE eliminado_en IS NULL');

        // --- 3. Categoría B y Pivotes con atributos (solo creado_en + actualizado_en) ---
        foreach ([
            'catalogo.combo_grupos',
            'catalogo.menu_productos',
            'catalogo.combo_items',
            'catalogo.combo_grupo_opciones',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->timestampTz('creado_en')->useCurrent();
                $table->timestampTz('actualizado_en')->useCurrent();
            });
        }

        // --- 4. Enriquecimiento e inmutabilidad de auditoria.audit_logs ---
        Schema::table('auditoria.audit_logs', function (Blueprint $table): void {
            $table->text('entidad')->nullable();
            $table->text('entidad_id')->nullable();
            $table->jsonb('valores_anteriores')->nullable();
            $table->jsonb('valores_nuevos')->nullable();
            $table->unsignedBigInteger('terminal_id')->nullable();
            $table->text('user_agent')->nullable();
            $table->text('motivo')->nullable();

            $table->foreign('terminal_id', 'auditoria_audit_logs_terminal_id_fk')
                ->references('id')
                ->on('seguridad.terminales')
                ->restrictOnDelete();
        });

        DB::statement('CREATE INDEX idx_audit_entidad ON auditoria.audit_logs (entidad, entidad_id, creado_en DESC)');

        DB::statement('ALTER TABLE auditoria.audit_logs DROP CONSTRAINT IF EXISTS chk_audit_logs_estado');
        DB::statement("ALTER TABLE auditoria.audit_logs ADD CONSTRAINT chk_audit_logs_estado CHECK (estado IN ('info', 'ok', 'error', 'denegado'))");

        DB::statement('ALTER TABLE auditoria.audit_logs DROP CONSTRAINT IF EXISTS auditoria_audit_logs_usuario_id_fk');
        DB::statement('ALTER TABLE auditoria.audit_logs ADD CONSTRAINT auditoria_audit_logs_usuario_id_fk FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION auditoria.prevent_audit_log_mutation()
            RETURNS TRIGGER AS $$
            BEGIN
                RAISE EXCEPTION 'auditoria.audit_logs es inmutable: no se permite UPDATE ni DELETE';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_audit_logs_immutable
            BEFORE UPDATE OR DELETE ON auditoria.audit_logs
            FOR EACH ROW EXECUTE FUNCTION auditoria.prevent_audit_log_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trg_audit_logs_immutable ON auditoria.audit_logs;
            DROP FUNCTION IF EXISTS auditoria.prevent_audit_log_mutation();
        SQL);

        DB::statement('DROP INDEX IF EXISTS auditoria.idx_audit_entidad');
        Schema::table('auditoria.audit_logs', function (Blueprint $table): void {
            $table->dropForeign('auditoria_audit_logs_terminal_id_fk');
            $table->dropColumn([
                'entidad',
                'entidad_id',
                'valores_anteriores',
                'valores_nuevos',
                'terminal_id',
                'user_agent',
                'motivo',
            ]);
        });
    }

    private function addBlameableAndSoftDelete(string $tableName, bool $addCreated, bool $addUpdated): void
    {
        $slug = str_replace('.', '_', $tableName);

        Schema::table($tableName, function (Blueprint $table) use ($slug, $addCreated, $addUpdated): void {
            if ($addCreated) {
                $table->timestampTz('creado_en')->useCurrent();
            }
            if ($addUpdated) {
                $table->timestampTz('actualizado_en')->useCurrent();
            }
            $table->timestampTz('eliminado_en')->nullable();
            $table->unsignedBigInteger('creado_por_id')->nullable();
            $table->unsignedBigInteger('actualizado_por_id')->nullable();
            $table->unsignedBigInteger('eliminado_por_id')->nullable();

            $table->foreign('creado_por_id', "{$slug}_creado_por_fk")
                ->references('id')
                ->on('seguridad.usuarios')
                ->restrictOnDelete();
            $table->foreign('actualizado_por_id', "{$slug}_actualizado_por_fk")
                ->references('id')
                ->on('seguridad.usuarios')
                ->restrictOnDelete();
            $table->foreign('eliminado_por_id', "{$slug}_eliminado_por_fk")
                ->references('id')
                ->on('seguridad.usuarios')
                ->restrictOnDelete();
        });
    }
};
