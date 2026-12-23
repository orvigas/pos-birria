<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalogo\Actions\RegistrarComponentesComboAction;
use App\Modules\Catalogo\DTOs\ComboComponenteDTO;
use App\Modules\Catalogo\DTOs\ComboGrupoDTO;
use App\Modules\Catalogo\DTOs\ComboGrupoOpcionDTO;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Seeder;

/**
 * Seeder opcional (NO invocado desde DatabaseSeeder) con el catálogo real
 * deduplicado de Birriería El Muñeco (proveniente de finanzas-birria).
 */
class BirriaCatalogoSeeder extends Seeder
{
    public function run(): void
    {
        Producto::withoutAuditing(function (): void {
            $this->seedCatalogo();
        });

        $this->call([ReglasUpsellSeeder::class, SinonimosSeeder::class]);
    }

    private function seedCatalogo(): void
    {
        $this->call(CatalogoBaseSeeder::class);

        $categorias = Categoria::query()->get()->keyBy('nombre');

        // 1. Horarios y días
        $horarioFinde = Horario::query()->updateOrCreate(
            ['nombre' => 'Fin de semana (8:30-15:00)'],
            ['hora_inicio' => '08:30:00', 'hora_fin' => '15:00:00', 'activo' => true],
        );
        foreach ([6, 7] as $dia) {
            HorarioDia::query()->firstOrCreate(['horario_id' => $horarioFinde->id, 'dia_semana' => $dia]);
        }

        $horarioSemana = Horario::query()->updateOrCreate(
            ['nombre' => 'Martes a Viernes'],
            ['hora_inicio' => '08:30:00', 'hora_fin' => '15:00:00', 'activo' => true],
        );
        foreach ([2, 3, 4, 5] as $dia) {
            HorarioDia::query()->firstOrCreate(['horario_id' => $horarioSemana->id, 'dia_semana' => $dia]);
        }

        // 2. Menús
        $menuBirria = Menu::query()->updateOrCreate(
            ['nombre' => 'Menú Birria Fin de Semana'],
            ['descripcion' => 'Birria, quesabirrias, consomé, bebidas y paquetes familiares.', 'activo' => true],
        );
        $menuMolotes = Menu::query()->updateOrCreate(
            ['nombre' => 'Menú Molotes Entre Semana'],
            ['descripcion' => 'Molotes, bebidas y promociones de martes a viernes.', 'activo' => true],
        );

        $menuBirria->horarios()->syncWithoutDetaching([$horarioFinde->id]);
        $menuMolotes->horarios()->syncWithoutDetaching([$horarioSemana->id]);

        // 3. Modificador: Extra de queso ($5), disponible solo en los molotes
        $quesoExtra = Modificador::query()->updateOrCreate(
            ['nombre' => 'Extra de queso'],
            ['precio_extra_mxn' => '5.00', 'activo' => true],
        );

        // 4. Productos simples — Birria
        $productosBirria = [
            ['nombre' => 'Taco de Birria', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Quesabirria', 'precio' => '45.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Birria Grande', 'precio' => '115.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Birria Chica', 'precio' => '75.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Birriamen', 'precio' => '120.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Consomé (sin carne)', 'precio' => '45.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Orden de 3 Quesabirrias', 'precio' => '135.00', 'cat' => 'Alimentos', 'descripcion' => '3 quesabirrias con consomé de cortesía (8 oz).'],
            ['nombre' => 'Birria 1/2 Kilo', 'precio' => '240.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Birria 1 Kilo', 'precio' => '460.00', 'cat' => 'Alimentos'],
        ];

        // 5. Productos simples — Molotes
        $productosMolotes = [
            ['nombre' => 'Molote de Tinga de Pollo', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Picadillo', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Papas con Chorizo', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Setas', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Champiñones', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Huitlacoche', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Queso', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Birria', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Rajas con Queso', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Requesón', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Chicharrón Prensado', 'precio' => '32.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote Combinado', 'precio' => '35.00', 'cat' => 'Alimentos'],
        ];

        // 6. Bebidas deduplicadas (compartidas entre ambos menús)
        $bebidas = [
            ['nombre' => 'Refresco', 'precio' => '30.00', 'cat' => 'Bebidas'],
            ['nombre' => 'Agua Fresca 1/2 Litro', 'precio' => '25.00', 'cat' => 'Bebidas'],
            ['nombre' => 'Agua Fresca 1 Litro', 'precio' => '45.00', 'cat' => 'Bebidas'],
            ['nombre' => 'Agua Natural 1/2 Litro', 'precio' => '15.00', 'cat' => 'Bebidas'],
            ['nombre' => 'Café de Olla', 'precio' => '25.00', 'cat' => 'Bebidas'],
        ];

        $catalogo = [];
        $orden = 1;

        foreach ($productosBirria as $item) {
            $p = $this->upsertProducto($item['nombre'], $item['precio'], TipoProducto::Simple, $categorias[$item['cat']]->id, $item['descripcion'] ?? null);
            $p->modificadores()->detach($quesoExtra->id);
            $menuBirria->productos()->syncWithoutDetaching([$p->id => ['orden_display' => $orden++, 'activo' => true]]);
            $catalogo[$item['nombre']] = $p;
        }

        $ordenMolote = 1;
        $moloteIds = [];
        foreach ($productosMolotes as $item) {
            $p = $this->upsertProducto($item['nombre'], $item['precio'], TipoProducto::Simple, $categorias[$item['cat']]->id);
            $p->modificadores()->syncWithoutDetaching([$quesoExtra->id]);
            $menuMolotes->productos()->syncWithoutDetaching([$p->id => ['orden_display' => $ordenMolote++, 'activo' => true]]);
            $catalogo[$item['nombre']] = $p;
            $moloteIds[] = $p->id;
        }

        foreach ($bebidas as $item) {
            $p = $this->upsertProducto($item['nombre'], $item['precio'], TipoProducto::Simple, $categorias[$item['cat']]->id);
            $menuBirria->productos()->syncWithoutDetaching([$p->id => ['orden_display' => $orden++, 'activo' => true]]);
            $menuMolotes->productos()->syncWithoutDetaching([$p->id => ['orden_display' => $ordenMolote++, 'activo' => true]]);
            $catalogo[$item['nombre']] = $p;
        }

        // 7. Combos (1 nivel plano: fijos + grupos elegibles)
        $registrarCombo = app(RegistrarComponentesComboAction::class);

        $paqueteFamiliar = $this->upsertProducto(
            'Festín Familiar: 6 Quesabirrias, 2 Consomés y 2 L de Agua',
            '329.00',
            TipoProducto::Combo,
            $categorias['Promociones']->id,
            '2 órdenes de 3 quesabirrias, cada una con su consomé de cortesía, y 2 aguas frescas de 1 litro.',
        );
        $menuBirria->productos()->syncWithoutDetaching([$paqueteFamiliar->id => ['orden_display' => $orden++, 'activo' => true]]);
        $registrarCombo->execute(
            combo: $paqueteFamiliar,
            componentesFijos: [
                new ComboComponenteDTO($catalogo['Orden de 3 Quesabirrias']->id, 2),
                new ComboComponenteDTO($catalogo['Agua Fresca 1 Litro']->id, 2),
            ],
        );

        $comboPareja = $this->upsertProducto(
            'Dúo Birriero: 2 Órdenes de Quesabirrias + 1 Taco',
            '285.00',
            TipoProducto::Combo,
            $categorias['Promociones']->id,
            '2 órdenes de 3 quesabirrias con su consomé de cortesía y 1 taco de birria.',
        );
        $menuBirria->productos()->syncWithoutDetaching([$comboPareja->id => ['orden_display' => $orden++, 'activo' => true]]);
        $registrarCombo->execute(
            combo: $comboPareja,
            componentesFijos: [
                new ComboComponenteDTO($catalogo['Orden de 3 Quesabirrias']->id, 2),
                new ComboComponenteDTO($catalogo['Taco de Birria']->id, 1),
            ],
        );

        $comboSemana = $this->upsertProducto(
            'Antojo Entre Semana: 2 Molotes + Bebida',
            '80.00',
            TipoProducto::Combo,
            $categorias['Promociones']->id,
        );
        $menuMolotes->productos()->syncWithoutDetaching([$comboSemana->id => ['orden_display' => $ordenMolote++, 'activo' => true]]);
        $registrarCombo->execute(
            combo: $comboSemana,
            gruposElegibles: [
                new ComboGrupoDTO(
                    nombre: 'Elige 2 Molotes',
                    cantidadRequerida: 2,
                    ordenDisplay: 1,
                    opciones: array_map(fn (int $id): ComboGrupoOpcionDTO => new ComboGrupoOpcionDTO($id), $moloteIds),
                ),
                new ComboGrupoDTO(
                    nombre: 'Elige 1 Bebida',
                    cantidadRequerida: 1,
                    ordenDisplay: 2,
                    opciones: array_map(
                        fn (string $nombre): ComboGrupoOpcionDTO => new ComboGrupoOpcionDTO($catalogo[$nombre]->id),
                        ['Refresco', 'Agua Fresca 1/2 Litro', 'Café de Olla'],
                    ),
                ),
            ],
        );

        $trioMolotes = $this->upsertProducto(
            'Tripleta Molotera: 3 Molotes a tu Gusto',
            '85.00',
            TipoProducto::Combo,
            $categorias['Promociones']->id,
        );
        $menuMolotes->productos()->syncWithoutDetaching([$trioMolotes->id => ['orden_display' => $ordenMolote++, 'activo' => true]]);
        $registrarCombo->execute(
            combo: $trioMolotes,
            gruposElegibles: [
                new ComboGrupoDTO(
                    nombre: 'Elige 3 Molotes',
                    cantidadRequerida: 3,
                    ordenDisplay: 1,
                    opciones: array_map(fn (int $id): ComboGrupoOpcionDTO => new ComboGrupoOpcionDTO($id), $moloteIds),
                ),
            ],
        );
    }

    private function upsertProducto(string $nombre, string $precio, TipoProducto $tipo, int $categoriaId, ?string $descripcion = null): Producto
    {
        $producto = Producto::query()->updateOrCreate(
            ['nombre' => $nombre],
            [
                'tipo' => $tipo,
                'precio_base_mxn' => $precio,
                'tasa_iva' => '0.0000',
                'activo' => true,
                ...($descripcion !== null ? ['descripcion' => $descripcion] : []),
            ],
        );

        $producto->categorias()->syncWithoutDetaching([$categoriaId]);

        return $producto;
    }
}
