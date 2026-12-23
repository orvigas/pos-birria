<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeederUnicoTest extends TestCase
{
    use RefreshDatabase;

    public function test_deja_una_instalacion_lista_sin_productos_por_kilo_ni_datos_bancarios(): void
    {
        Storage::fake('public');
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, Producto::query()->activos()->where('nombre', 'like', '%Kilo%')->count());
        $this->assertSame(2, Producto::query()->where('nombre', 'like', '%Kilo%')->count());
        $this->assertSame('', (string) ConfiguracionParametro::query()->where('llave', 'pagos.clabe')->value('valor'));
        Storage::disk('public')->assertExists(DB::table('catalogo.imagenes')->value('ruta'));
        // La secuencia continúa después de los ids sembrados
        $this->assertGreaterThan((int) Producto::query()->max('id') - 1, Producto::factory()->create()->id);
    }

    public function test_volver_a_sembrar_no_pisa_lo_editado_en_admin(): void
    {
        Storage::fake('public');
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);
        DB::table('catalogo.productos')->where('nombre', 'Quesabirria')->update(['precio_base_mxn' => '99.00', 'activo' => false]);
        DB::table('catalogo.menu_productos')->limit(1)->delete();
        $enMenus = DB::table('catalogo.menu_productos')->count();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('catalogo.productos', ['nombre' => 'Quesabirria', 'precio_base_mxn' => '99.00', 'activo' => false]);
        $this->assertSame($enMenus, DB::table('catalogo.menu_productos')->count());
    }

    public function test_el_archivo_de_columnas_para_phpstan_coincide_con_la_base(): void
    {
        $texto = (string) file_get_contents(database_path('schema/columnas-phpstan.sql'));
        preg_match_all('/CREATE TABLE `([^`]+)` \((.*)\);/', $texto, $tablas, PREG_SET_ORDER);
        $enArchivo = [];
        foreach ($tablas as [, $tabla, $columnas]) {
            preg_match_all('/`([^`]+)`/', $columnas, $nombres);
            foreach ($nombres[1] as $columna) {
                $enArchivo[] = "{$tabla}.{$columna}";
            }
        }

        $enBase = DB::table('information_schema.columns')
            ->whereNotIn('table_schema', ['pg_catalog', 'information_schema'])
            ->where('table_name', '!=', 'migrations')
            ->get(['table_schema', 'table_name', 'column_name'])
            ->map(static fn (object $c): string => ($c->table_schema === 'public' ? '' : $c->table_schema.'.').$c->table_name.'.'.$c->column_name)
            ->all();

        $this->assertEqualsCanonicalizing($enBase, $enArchivo);
    }
}
