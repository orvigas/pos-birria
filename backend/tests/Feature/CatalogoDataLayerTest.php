<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use Carbon\CarbonImmutable;
use Database\Seeders\BirriaCatalogoSeeder;
use Database\Seeders\CatalogoBaseSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CatalogoDataLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogo_base_seeder_crea_categorias_y_sys_custom_de_forma_idempotente(): void
    {
        $this->seed(CatalogoBaseSeeder::class);
        $this->seed(CatalogoBaseSeeder::class);

        $nombres = Categoria::query()->ordenados()->pluck('nombre')->all();
        $this->assertSame(['Alimentos', 'Bebidas', 'Promociones', 'Extras'], $nombres);

        $custom = Producto::query()->with('categorias')->where('sku', 'SYS-CUSTOM')->firstOrFail();
        $this->assertSame('Pedido Especial', $custom->nombre);
        $this->assertSame(TipoProducto::Especial, $custom->tipo);
        $this->assertSame('0.00', $custom->precio_base_mxn);
        $this->assertSame(['Extras'], $custom->categorias->pluck('nombre')->all());
    }

    public function test_database_seeder_mantiene_base_limpia_sin_productos_de_menu_demo(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Solo productos de sistema (SYS-CUSTOM y SYS-DELIVERY) existen al arrancar producción limpia
        $this->assertSame(2, Producto::query()->count());
        $this->assertDatabaseHas('catalogo.productos', ['sku' => 'SYS-CUSTOM']);
        $this->assertDatabaseHas('catalogo.productos', ['sku' => 'SYS-DELIVERY']);
    }

    public function test_scopes_de_producto_por_categoria_y_menu_vigente_sin_duplicar_bebidas(): void
    {
        $bebidas = Categoria::factory()->create(['nombre' => 'Bebidas', 'orden_display' => 2]);
        $alimentos = Categoria::factory()->create(['nombre' => 'Alimentos', 'orden_display' => 1]);

        $agua = Producto::factory()->create(['nombre' => 'Agua 1L', 'precio_base_mxn' => '35.00']);
        $taco = Producto::factory()->create(['nombre' => 'Taco de Birria', 'precio_base_mxn' => '32.00']);
        $molote = Producto::factory()->create(['nombre' => 'Molote de Tinga', 'precio_base_mxn' => '30.00']);

        $agua->categorias()->attach($bebidas->id);
        $taco->categorias()->attach($alimentos->id);
        $molote->categorias()->attach($alimentos->id);

        // Horario Fin de Semana (Sábado=6, Domingo=7, 08:00-15:00)
        $horarioFinde = Horario::factory()->create([
            'nombre' => 'Fin de semana',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '15:00:00',
        ]);
        HorarioDia::query()->insert([
            ['horario_id' => $horarioFinde->id, 'dia_semana' => 6],
            ['horario_id' => $horarioFinde->id, 'dia_semana' => 7],
        ]);

        // Horario Entre Semana (Martes=2 a Viernes=5, 13:00-21:00)
        $horarioSemana = Horario::factory()->create([
            'nombre' => 'Martes a Viernes',
            'hora_inicio' => '13:00:00',
            'hora_fin' => '21:00:00',
        ]);
        HorarioDia::query()->insert([
            ['horario_id' => $horarioSemana->id, 'dia_semana' => 2],
            ['horario_id' => $horarioSemana->id, 'dia_semana' => 3],
            ['horario_id' => $horarioSemana->id, 'dia_semana' => 4],
            ['horario_id' => $horarioSemana->id, 'dia_semana' => 5],
        ]);

        $menuBirria = Menu::factory()->create(['nombre' => 'Menú Birria']);
        $menuMolotes = Menu::factory()->create(['nombre' => 'Menú Molotes']);

        $menuBirria->horarios()->attach($horarioFinde->id);
        $menuMolotes->horarios()->attach($horarioSemana->id);

        // Misma fila de Agua 1L en ambos menús sin duplicar producto
        $menuBirria->productos()->attach([
            $taco->id => ['orden_display' => 1, 'activo' => true],
            $agua->id => ['orden_display' => 2, 'activo' => true],
        ]);
        $menuMolotes->productos()->attach([
            $molote->id => ['orden_display' => 1, 'activo' => true],
            $agua->id => ['precio_menu_mxn' => '38.00', 'orden_display' => 2, 'activo' => true],
        ]);

        $domingo10am = CarbonImmutable::parse('2026-12-20 10:00:00');
        $miercoles3pm = CarbonImmutable::parse('2026-12-16 15:00:00');

        $this->assertSame(
            ['Menú Birria'],
            Menu::query()->vigentesEn($domingo10am)->pluck('nombre')->all(),
        );
        $this->assertSame(
            ['Menú Molotes'],
            Menu::query()->vigentesEn($miercoles3pm)->pluck('nombre')->all(),
        );
        $this->assertSame(
            ['Agua 1L'],
            Producto::query()->activos()->enCategoria('Bebidas')->pluck('nombre')->all(),
        );
    }

    public function test_constraint_rechaza_dia_semana_fuera_de_rango(): void
    {
        $horario = Horario::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('chk_horario_dias_dia_semana');

        DB::table('catalogo.horario_dias')->insert([
            'horario_id' => $horario->id,
            'dia_semana' => 8,
        ]);
    }

    public function test_constraint_rechaza_tipo_producto_invalido(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('chk_productos_tipo');

        DB::table('catalogo.productos')->insert([
            'nombre' => 'Producto Tipo Invalido',
            'tipo' => 'inexistente',
            'precio_base_mxn' => 10,
        ]);
    }

    public function test_constraint_rechaza_precio_base_negativo(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('chk_productos_precio_base');

        DB::table('catalogo.productos')->insert([
            'nombre' => 'Producto Negativo',
            'tipo' => 'simple',
            'precio_base_mxn' => -5,
        ]);
    }

    public function test_birria_catalogo_seeder_opcional_es_idempotente_y_modela_negocio_real(): void
    {
        $this->seed(CatalogoBaseSeeder::class);
        $this->seed(BirriaCatalogoSeeder::class);
        $this->seed(BirriaCatalogoSeeder::class);

        // Queso extra es modificador ($5), NO producto
        $queso = Modificador::query()->where('nombre', 'Queso extra')->firstOrFail();
        $this->assertSame('5.00', $queso->precio_extra_mxn);

        // Consomé 1/2 Litro existe como producto simple para desglose de Paquete Familiar
        $consomeMedio = Producto::query()->where('nombre', 'Consomé 1/2 Litro')->firstOrFail();
        $this->assertSame(TipoProducto::Simple, $consomeMedio->tipo);

        // Orden de Quesabirrias es simple (decisión confirmada por el usuario)
        $ordenQuesa = Producto::query()->where('nombre', 'Orden de Quesabirrias')->firstOrFail();
        $this->assertSame(TipoProducto::Simple, $ordenQuesa->tipo);

        // Paquete Familiar tiene componentes fijos en combo_items
        $paqueteFamiliar = Producto::query()
            ->with('componentesCombo')
            ->where('nombre', 'Paquete Familiar 6 Quesabirrias + 1/2L Consomé')
            ->firstOrFail();
        $this->assertSame(TipoProducto::Combo, $paqueteFamiliar->tipo);
        $this->assertCount(2, $paqueteFamiliar->componentesCombo);

        // Combo Entre Semana tiene 2 grupos elegibles (2 Molotes + 1 Bebida)
        $comboSemana = Producto::query()
            ->with('gruposCombo.opciones')
            ->where('nombre', 'Combo Entre Semana')
            ->firstOrFail();
        $this->assertSame(TipoProducto::Combo, $comboSemana->tipo);
        $this->assertCount(2, $comboSemana->gruposCombo);
        $this->assertSame(
            [2, 1],
            $comboSemana->gruposCombo->sortBy('orden_display')->pluck('cantidad_requerida')->all(),
        );
    }
}
