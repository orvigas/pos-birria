<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Producto;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Tkt050CatalogoMolotesSyncMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migracion_sync_catalogo_molotes_y_promociones_es_idempotente_y_respeta_fks(): void
    {
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $now = now()->format('Y-m-d H:i:sP');

        // Simular estado previo a TKT-050 en producción
        DB::table('catalogo.productos')->where('id', 12)->update([
            'nombre' => 'Molote de Queso',
            'precio_base_mxn' => '30.00',
        ]);
        DB::table('catalogo.productos')->where('id', 16)->update([
            'precio_base_mxn' => '32.00',
        ]);

        foreach ([14 => 'Molote de Rajas con Queso', 15 => 'Molote de Requesón'] as $id => $nombre) {
            DB::table('catalogo.productos')->updateOrInsert(
                ['id' => $id],
                [
                    'nombre' => $nombre,
                    'tipo' => 'simple',
                    'precio_base_mxn' => '30.00',
                    'tasa_iva' => '0.0000',
                    'activo' => true,
                    'agotado_hoy' => false,
                    'creado_en' => $now,
                    'actualizado_en' => $now,
                    'eliminado_en' => null,
                ],
            );

            DB::table('catalogo.menu_productos')->updateOrInsert(
                ['menu_id' => 2, 'producto_id' => $id],
                ['orden_display' => $id, 'activo' => true, 'creado_en' => $now, 'actualizado_en' => $now],
            );
            DB::table('catalogo.producto_categorias')->updateOrInsert(
                ['producto_id' => $id, 'categoria_id' => 1],
                [],
            );
            DB::table('catalogo.producto_modificadores')->updateOrInsert(
                ['producto_id' => $id, 'modificador_id' => 1],
                [],
            );
        }

        // FK ON DELETE RESTRICT apuntando a id=14 para garantizar que no se hace DELETE físico
        DB::table('recetas.recetas')->insert([
            'producto_id' => 14,
            'rendimiento_porciones' => '1.0000',
            'activa' => true,
            'creado_en' => $now,
            'actualizado_en' => $now,
        ]);

        $gruposMolotes = DB::table('catalogo.combo_grupos')
            ->whereIn('combo_producto_id', [25, 26])
            ->where('nombre', 'like', '%Molote%')
            ->pluck('id');

        DB::table('catalogo.combo_grupo_opciones')
            ->whereIn('combo_grupo_id', $gruposMolotes->all())
            ->where('producto_id', 18)
            ->update(['precio_extra_mxn' => '0.00']);

        DB::table('catalogo.productos')->where('id', 25)->update([
            'descripcion' => 'Elige 2 molotes artesanales de tu sabor favorito más 1 bebida refrescante.',
        ]);
        DB::table('catalogo.combo_grupos')
            ->where('combo_producto_id', 25)
            ->where('nombre', 'like', 'Elige 1 Bebida%')
            ->update(['nombre' => 'Elige 1 Bebida']);

        DB::table('catalogo.producto_sinonimos')
            ->where('sinonimo', 'molote de queso')
            ->delete();

        /** @var Migration $migracion */
        $migracion = require database_path('migrations/2026_12_28_000003_sync_catalogo_molotes_y_promociones.php');

        // Ejecutar dos veces para verificar idempotencia estricta
        $migracion->up();
        $migracion->up();

        $quesoOaxaca = Producto::query()->findOrFail(12);
        $this->assertSame('Molote de Queso Oaxaca', $quesoOaxaca->nombre);
        $this->assertSame('30.00', (string) $quesoOaxaca->precio_base_mxn);

        $chicharron = Producto::query()->findOrFail(16);
        $this->assertSame('30.00', (string) $chicharron->precio_base_mxn);

        $combinado = Producto::query()->findOrFail(18);
        $this->assertSame('35.00', (string) $combinado->precio_base_mxn);

        // id=14 y id=15 conservan fila por FK pero quedan inactivos y con soft-delete, y sin pivotes
        foreach ([14, 15] as $obsoletoId) {
            $obsoleto = DB::table('catalogo.productos')->where('id', $obsoletoId)->first();
            $this->assertNotNull($obsoleto);
            $this->assertFalse((bool) $obsoleto->activo);
            $this->assertNotNull($obsoleto->eliminado_en);

            $this->assertSame(0, DB::table('catalogo.menu_productos')->where('producto_id', $obsoletoId)->count());
            $this->assertSame(0, DB::table('catalogo.producto_modificadores')->where('producto_id', $obsoletoId)->count());
            $this->assertSame(0, DB::table('catalogo.combo_grupo_opciones')->where('producto_id', $obsoletoId)->count());
            $this->assertSame(0, DB::table('catalogo.producto_categorias')->where('producto_id', $obsoletoId)->count());
            $this->assertSame(0, DB::table('catalogo.producto_imagenes')->where('producto_id', $obsoletoId)->count());
        }

        // Exactamente 10 molotes activos
        $molotesActivos = Producto::query()
            ->activos()
            ->whereNull('eliminado_en')
            ->where('nombre', 'like', 'Molote %')
            ->count();
        $this->assertSame(10, $molotesActivos);

        // Molote Combinado (id=18) con precio_extra_mxn = 5.00 en combos 25 y 26
        foreach ($gruposMolotes as $grupoId) {
            $extra = DB::table('catalogo.combo_grupo_opciones')
                ->where('combo_grupo_id', $grupoId)
                ->where('producto_id', 18)
                ->value('precio_extra_mxn');
            $this->assertSame('5.00', (string) $extra);
        }

        // Promoción id=25 con agua fresca 1/2 litro explicitada
        $antojo = Producto::query()->findOrFail(25);
        $this->assertStringContainsString('1/2 litro', (string) $antojo->descripcion);
        $this->assertTrue(
            DB::table('catalogo.combo_grupos')
                ->where('combo_producto_id', 25)
                ->where('nombre', 'Elige 1 Bebida (Agua fresca 1/2 litro)')
                ->exists(),
        );

        // Sinónimo 'molote de queso' -> 12 (sin duplicar al correr 2 veces)
        $this->assertSame(
            1,
            DB::table('catalogo.producto_sinonimos')
                ->where('sinonimo', 'molote de queso')
                ->where('producto_id', 12)
                ->whereNull('eliminado_en')
                ->count(),
        );
    }
}
