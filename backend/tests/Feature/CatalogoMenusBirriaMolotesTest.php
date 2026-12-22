<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use Database\Seeders\BirriaCatalogoSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogoMenusBirriaMolotesTest extends TestCase
{
    use RefreshDatabase;

    private const PRECIOS = [
        'Taco de Birria' => '30.00',
        'Quesabirria' => '45.00',
        'Birria Grande' => '115.00',
        'Birria Chica' => '75.00',
        'Birriamen' => '120.00',
        'Consomé (sin carne)' => '45.00',
        'Molote de Tinga de Pollo' => '30.00',
        'Molote de Picadillo' => '30.00',
        'Molote de Papas con Chorizo' => '30.00',
        'Molote de Setas' => '30.00',
        'Molote de Champiñones' => '30.00',
        'Molote de Huitlacoche' => '30.00',
        'Molote de Queso' => '30.00',
        'Molote de Birria' => '30.00',
        'Refresco' => '30.00',
        'Agua Fresca 1/2 Litro' => '25.00',
        'Agua Fresca 1 Litro' => '45.00',
        'Agua Natural 1/2 Litro' => '15.00',
        // Se conservan aunque no estaban en la lista nueva
        'Orden de 3 Quesabirrias' => '135.00',
        'Festín Familiar: 6 Quesabirrias, 2 Consomés y 2 L de Agua' => '329.00',
        'Dúo Birriero: 2 Órdenes de Quesabirrias + 1 Taco' => '285.00',
        'Antojo Entre Semana: 2 Molotes + Bebida' => '80.00',
        'Tripleta Molotera: 3 Molotes a tu Gusto' => '85.00',
        'Molote de Requesón' => '30.00',
        'Café de Olla' => '25.00',
    ];

    public function test_catalogo_nuevo_tiene_precios_horarios_y_promos_descriptivas(): void
    {
        $this->seed(BirriaCatalogoSeeder::class);
        $this->seed(BirriaCatalogoSeeder::class);

        $this->assertPrecios();
        $this->assertHorario('Menú Birria Fin de Semana', [6, 7]);
        $this->assertHorario('Menú Molotes Entre Semana', [2, 3, 4, 5]);
        $this->assertEqualsCanonicalizing([
            'Festín Familiar: 6 Quesabirrias, 2 Consomés y 2 L de Agua',
            'Dúo Birriero: 2 Órdenes de Quesabirrias + 1 Taco',
            'Antojo Entre Semana: 2 Molotes + Bebida',
            'Tripleta Molotera: 3 Molotes a tu Gusto',
        ], Producto::query()->where('tipo', 'combo')->pluck('nombre')->all());
    }

    public function test_combos_reflejan_las_ordenes_con_consome_y_limitan_bebidas(): void
    {
        $this->seed(BirriaCatalogoSeeder::class);

        $this->assertCombos();
        $this->assertStringContainsString('consomé de cortesía (8 oz)', (string) $this->producto('Orden de 3 Quesabirrias')->descripcion);
        $this->assertSame(
            ['Consomé (sin carne)'],
            Producto::query()->activos()->where('nombre', 'like', 'Consomé%')->pluck('nombre')->all(),
        );
    }

    public function test_extra_de_queso_solo_se_ofrece_en_molotes(): void
    {
        $this->seed(BirriaCatalogoSeeder::class);

        $this->assertExtraSoloEnMolotes();
    }

    public function test_migracion_renombra_sin_duplicar_y_conserva_ids(): void
    {
        $this->seed(BirriaCatalogoSeeder::class);
        foreach (['Consomé Chico', 'Consomé Grande', 'Consomé 1/2 Litro'] as $consome) {
            Producto::factory()->create(['nombre' => $consome]);
        }
        $total = Producto::query()->count();
        $ids = Producto::query()->pluck('id', 'nombre');

        // Regresa a los nombres, precios y extras anteriores
        foreach ([
            'Quesabirria' => ['Quesabirria Individual', '38.00'],
            'Molote de Queso' => ['Molote de Quesillo', '30.00'],
            'Agua Fresca 1 Litro' => ['Agua 1 Litro', '35.00'],
            'Antojo Entre Semana: 2 Molotes + Bebida' => ['Combo Entre Semana', '80.00'],
            'Orden de 3 Quesabirrias' => ['Orden de Quesabirrias', '95.00'],
            'Festín Familiar: 6 Quesabirrias, 2 Consomés y 2 L de Agua' => ['Paquete Familiar 6 Quesabirrias + 1/2L Consomé', '260.00'],
            'Dúo Birriero: 2 Órdenes de Quesabirrias + 1 Taco' => ['Combo Pareja Birriera', '210.00'],
        ] as $nuevo => [$anterior, $precio]) {
            Producto::query()->where('nombre', $nuevo)->firstOrFail()
                ->update(['nombre' => $anterior, 'precio_base_mxn' => $precio]);
        }
        $queso = Modificador::query()->where('nombre', 'Extra de queso')->firstOrFail();
        $queso->update(['nombre' => 'Queso extra']);
        Producto::query()->where('nombre', 'Taco de Birria')->firstOrFail()->modificadores()->attach($queso->id);
        Horario::query()->where('nombre', 'Fin de semana (8:30-15:00)')->firstOrFail()
            ->update(['nombre' => 'Fin de semana (8:00-15:00)', 'hora_inicio' => '08:00:00']);

        $this->migracion()->up();
        $this->migracion()->up();

        $this->assertSame($total, Producto::query()->count());
        $this->assertSame($ids->sort()->values()->all(), Producto::query()->orderBy('id')->pluck('id')->all());
        $this->assertSame(
            $ids['Quesabirria'],
            Producto::query()->where('nombre', 'Quesabirria')->value('id'),
        );
        $this->assertPrecios();
        $this->assertHorario('Menú Birria Fin de Semana', [6, 7]);
        $this->assertSame(1, Modificador::query()->count());
        $this->assertExtraSoloEnMolotes();
        $this->assertCombos();
        $this->assertSame(0, Producto::query()->activos()->whereIn('nombre', ['Consomé Chico', 'Consomé Grande', 'Consomé 1/2 Litro'])->count());
    }

    public function test_migracion_no_hace_nada_sin_catalogo_de_birria(): void
    {
        $this->migracion()->up();

        $this->assertSame(0, Producto::query()->count());
        $this->assertSame(0, Menu::query()->count());
    }

    private function producto(string $nombre): Producto
    {
        return Producto::query()->where('nombre', $nombre)->firstOrFail();
    }

    private function assertCombos(): void
    {
        $componentes = fn (string $combo): array => $this->producto($combo)->load('componentesCombo')->componentesCombo
            ->mapWithKeys(static fn (Producto $p): array => [$p->nombre => (int) $p->getRelation('pivot')->getAttribute('cantidad')])
            ->all();

        $this->assertEquals(
            ['Orden de 3 Quesabirrias' => 2, 'Agua Fresca 1 Litro' => 2],
            $componentes('Festín Familiar: 6 Quesabirrias, 2 Consomés y 2 L de Agua'),
        );
        $this->assertEquals(
            ['Orden de 3 Quesabirrias' => 2, 'Taco de Birria' => 1],
            $componentes('Dúo Birriero: 2 Órdenes de Quesabirrias + 1 Taco'),
        );

        $bebidas = $this->producto('Antojo Entre Semana: 2 Molotes + Bebida')->load('gruposCombo.opciones')->gruposCombo
            ->firstWhere('nombre', 'Elige 1 Bebida');
        $this->assertNotNull($bebidas);
        $this->assertEqualsCanonicalizing(
            ['Refresco', 'Agua Fresca 1/2 Litro', 'Café de Olla'],
            $bebidas->opciones->pluck('nombre')->all(),
        );
    }

    private function assertPrecios(): void
    {
        $precios = Producto::query()->pluck('precio_base_mxn', 'nombre');
        foreach (self::PRECIOS as $nombre => $precio) {
            $this->assertSame($precio, (string) ($precios[$nombre] ?? 'falta'), $nombre);
        }
    }

    /** @param list<int> $dias */
    private function assertHorario(string $menu, array $dias): void
    {
        $horarios = Menu::query()->where('nombre', $menu)->firstOrFail()->horarios;

        $this->assertCount(1, $horarios);
        $this->assertSame('08:30:00', $horarios[0]->hora_inicio);
        $this->assertSame('15:00:00', $horarios[0]->hora_fin);
        $this->assertEqualsCanonicalizing($dias, $horarios[0]->dias->pluck('dia_semana')->all());
    }

    private function assertExtraSoloEnMolotes(): void
    {
        $conExtra = Producto::query()->whereHas('modificadores')->pluck('nombre');
        $molotes = Producto::query()->where('nombre', 'like', 'Molote %')->pluck('nombre');

        $this->assertEqualsCanonicalizing($molotes->all(), $conExtra->all());
    }

    private function migracion(): Migration
    {
        return require database_path('migrations/2026_01_01_000015_actualizar_menus_birria_molotes.php');
    }
}
