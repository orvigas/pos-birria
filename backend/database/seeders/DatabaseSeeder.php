<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * Único seeder: carga datos.json (catálogos de sistema y catálogo real del negocio).
 *
 * Solo inserta donde no hay nada: nunca sobrescribe lo editado desde Admin, así que es
 * seguro en cada despliegue. Un dato nuevo para una instalación existente va en una migración.
 * No incluye usuarios, ventas, contactos ni datos bancarios.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<string, list<array<string, mixed>>> $datos */
        $datos = json_decode((string) File::get(database_path('seeders/datos.json')), true, 512, JSON_THROW_ON_ERROR);

        $productos = $datos['catalogo.productos'];
        $deSistema = array_values(array_filter($productos, static fn (array $p): bool => str_starts_with((string) $p['sku'], 'SYS-')));

        // Decidir antes de insertar nada
        $sinProductos = ! DB::table('catalogo.productos')->exists();
        $sembrarCatalogo = config('pos.sembrar_catalogo')
            && ! DB::table('catalogo.productos')->where(static fn ($q) => $q->whereNull('sku')->orWhere('sku', 'not like', 'SYS-%'))->exists();

        DB::transaction(function () use ($datos, $deSistema, $sinProductos, $sembrarCatalogo): void {
            $idsSistema = array_column($deSistema, 'id');

            foreach ($datos as $tabla => $filas) {
                if (! str_starts_with($tabla, 'catalogo.') || $tabla === 'catalogo.categorias') {
                    $this->sembrarSiVacia($tabla, $filas);
                } elseif ($sembrarCatalogo) {
                    $this->insertar($tabla, $filas);
                } elseif ($sinProductos && $tabla === 'catalogo.productos') {
                    // SYS-CUSTOM y SYS-DELIVERY son obligatorios aunque no se siembre el catálogo
                    $this->insertar($tabla, $deSistema);
                } elseif ($sinProductos && $tabla === 'catalogo.producto_categorias') {
                    $this->insertar($tabla, array_values(array_filter($filas, static fn (array $f): bool => in_array($f['producto_id'], $idsSistema, true))));
                }
            }
        });

        if ($sembrarCatalogo) {
            foreach (File::allFiles(database_path('seeders/media')) as $foto) {
                Storage::disk('public')->put($foto->getRelativePathname(), $foto->getContents());
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param  list<array<string, mixed>>  $filas */
    private function sembrarSiVacia(string $tabla, array $filas): void
    {
        if (! DB::table($tabla)->exists()) {
            $this->insertar($tabla, $filas);
        }
    }

    /** @param  list<array<string, mixed>>  $filas */
    private function insertar(string $tabla, array $filas): void
    {
        if ($filas === []) {
            return;
        }

        // Los ids vienen dados (columnas GENERATED ALWAYS): se respetan para conservar las relaciones
        $columnas = implode(', ', array_keys($filas[0]));
        DB::insert(
            "insert into {$tabla} ({$columnas}) overriding system value
             select {$columnas} from jsonb_populate_recordset(null::{$tabla}, ?::jsonb) on conflict do nothing",
            [json_encode($filas, JSON_THROW_ON_ERROR)],
        );

        // La secuencia debe continuar después del mayor id insertado
        if (array_key_exists('id', $filas[0])) {
            DB::statement("select setval(pg_get_serial_sequence('{$tabla}', 'id'), (select max(id) from {$tabla}))");
        }
    }
}
