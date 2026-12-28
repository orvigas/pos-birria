<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pos.orden_repartos')) {
            DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS pos.orden_repartos (
    orden_id bigint NOT NULL,
    repartidor_usuario_id bigint NOT NULL,
    tomado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    entregado_en timestamp(0) with time zone,
    CONSTRAINT orden_repartos_pkey PRIMARY KEY (orden_id),
    CONSTRAINT orden_repartos_orden_id_fkey FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE CASCADE,
    CONSTRAINT orden_repartos_repartidor_usuario_id_fkey FOREIGN KEY (repartidor_usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_orden_repartos_repartidor_entregado
    ON pos.orden_repartos (repartidor_usuario_id, entregado_en);
SQL);
        }

        // En instalaciones ya sembradas (producción), sincronizar de forma idempotente
        // los permisos y el rol repartidor. En bases vacías lo hará DatabaseSeeder desde datos.json.
        if (DB::table('seguridad.roles')->exists()) {
            $permVer = Permission::findOrCreate('pos.reparto.ver', 'sanctum');
            $permActualizar = Permission::findOrCreate('pos.reparto.actualizar', 'sanctum');

            $repartidor = Role::findOrCreate('repartidor', 'sanctum');
            $repartidor->givePermissionTo([$permVer, $permActualizar]);

            foreach (['administrador', 'gerente', 'cajero'] as $rolNombre) {
                $rol = Role::query()
                    ->where('name', $rolNombre)
                    ->where('guard_name', 'sanctum')
                    ->first();

                if ($rol !== null) {
                    $rol->givePermissionTo([$permVer, $permActualizar]);
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS pos.orden_repartos;');
    }
};
