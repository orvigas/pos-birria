<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SeguridadBaseSeeder extends Seeder
{
    public const GUARD = 'sanctum';

    /** @var list<string> */
    public const PERMISOS = [
        // Seguridad
        'seguridad.usuarios.gestionar',
        'seguridad.terminales.gestionar',
        // Catálogo
        'catalogo.ver',
        'catalogo.gestionar',
        'catalogo.productos.disponibilidad',
        // POS / Caja
        'pos.turno.abrir',
        'pos.turno.cerrar',
        'pos.caja.movimientos',
        'pos.ordenes.crear',
        'pos.ordenes.cobrar',
        'pos.ordenes.cancelar',
        // WhatsApp Handoff
        'whatsapp.handoff.atender',
        // Auditoría
        'auditoria.ver',
        // Configuración
        'configuracion.gestionar',
        // Fase 2: Inventario y Recetas
        'inventario.ver',
        'inventario.gestionar',
        'recetas.gestionar',
        // Fase 3: Finanzas (Mermas y Gastos)
        'finanzas.ver',
        'finanzas.gestionar',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISOS as $permiso) {
            Permission::findOrCreate($permiso, self::GUARD);
        }

        $admin = Role::findOrCreate('administrador', self::GUARD);
        $admin->syncPermissions(self::PERMISOS);

        $gerente = Role::findOrCreate('gerente', self::GUARD);
        $gerente->syncPermissions([
            'catalogo.ver',
            'catalogo.gestionar',
            'catalogo.productos.disponibilidad',
            'pos.turno.abrir',
            'pos.turno.cerrar',
            'pos.caja.movimientos',
            'pos.ordenes.crear',
            'pos.ordenes.cobrar',
            'pos.ordenes.cancelar',
            'whatsapp.handoff.atender',
            'auditoria.ver',
            'inventario.ver',
            'inventario.gestionar',
            'recetas.gestionar',
            'finanzas.ver',
            'finanzas.gestionar',
        ]);

        $cajero = Role::findOrCreate('cajero', self::GUARD);
        $cajero->syncPermissions([
            'catalogo.ver',
            'catalogo.productos.disponibilidad',
            'pos.turno.abrir',
            'pos.turno.cerrar',
            'pos.ordenes.crear',
            'pos.ordenes.cobrar',
            'whatsapp.handoff.atender',
        ]);

        Usuario::withoutAuditing(static function (): void {
            $terminal = Terminal::withTrashed()->firstOrCreate(
                ['codigo' => 'CAJA-01'],
                ['nombre' => 'Caja Principal', 'activa' => true],
            );

            if ($terminal->trashed()) {
                $terminal->restore();
            }
        });
    }
}
