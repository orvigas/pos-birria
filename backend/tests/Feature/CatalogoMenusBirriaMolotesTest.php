<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Producto;
use Database\Seeders\DatabaseSeeder;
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
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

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
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->assertCombos();
        $this->assertStringContainsString('consomé de cortesía (8 oz)', (string) $this->producto('Orden de 3 Quesabirrias')->descripcion);
        $this->assertSame(
            ['Consomé (sin carne)'],
            Producto::query()->activos()->where('nombre', 'like', 'Consomé%')->pluck('nombre')->all(),
        );
    }

    public function test_extra_de_queso_solo_se_ofrece_en_molotes(): void
    {
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->assertExtraSoloEnMolotes();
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
}
