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
    }

    private function seedCatalogo(): void
    {
        $this->call(CatalogoBaseSeeder::class);

        $categorias = Categoria::query()->get()->keyBy('nombre');

        // 1. Horarios y días
        $horarioFinde = Horario::query()->updateOrCreate(
            ['nombre' => 'Fin de semana (8:00-15:00)'],
            ['hora_inicio' => '08:00:00', 'hora_fin' => '15:00:00', 'activo' => true],
        );
        foreach ([6, 7] as $dia) {
            HorarioDia::query()->firstOrCreate(['horario_id' => $horarioFinde->id, 'dia_semana' => $dia]);
        }

        $horarioSemana = Horario::query()->updateOrCreate(
            ['nombre' => 'Martes a Viernes'],
            ['hora_inicio' => '13:00:00', 'hora_fin' => '21:00:00', 'activo' => true],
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

        // 3. Modificador: Queso extra ($5)
        $quesoExtra = Modificador::query()->updateOrCreate(
            ['nombre' => 'Queso extra'],
            ['precio_extra_mxn' => '5.00', 'activo' => true],
        );

        // 4. Productos simples — Birria
        $productosBirria = [
            ['nombre' => 'Taco de Birria', 'precio' => '32.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Quesabirria Individual', 'precio' => '38.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Orden de Quesabirrias', 'precio' => '95.00', 'cat' => 'Alimentos'], // simple (decisión confirmada)
            ['nombre' => 'Consomé Chico', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Consomé Grande', 'precio' => '55.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Consomé 1/2 Litro', 'precio' => '65.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Birria 1/2 Kilo', 'precio' => '240.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Birria 1 Kilo', 'precio' => '460.00', 'cat' => 'Alimentos'],
        ];

        // 5. Productos simples — Molotes
        $productosMolotes = [
            ['nombre' => 'Molote de Tinga', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Papa con Chorizo', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Quesillo', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Champiñones', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Rajas con Queso', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Requesón', 'precio' => '30.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Chicharrón Prensado', 'precio' => '32.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote de Birria', 'precio' => '38.00', 'cat' => 'Alimentos'],
            ['nombre' => 'Molote Combinado', 'precio' => '35.00', 'cat' => 'Alimentos'],
        ];

        // 6. Bebidas deduplicadas (compartidas entre ambos menús)
        $bebidas = [
            ['nombre' => 'Agua 1/2 Litro', 'precio' => '20.00', 'cat' => 'Bebidas'],
            ['nombre' => 'Agua 1 Litro', 'precio' => '35.00', 'cat' => 'Bebidas'],
            ['nombre' => 'Refresco', 'precio' => '28.00', 'cat' => 'Bebidas'],
            ['nombre' => 'Café de Olla', 'precio' => '25.00', 'cat' => 'Bebidas'],
        ];

        $catalogo = [];
        $orden = 1;

        foreach ($productosBirria as $item) {
            $p = $this->upsertProducto($item['nombre'], $item['precio'], TipoProducto::Simple, $categorias[$item['cat']]->id);
            $p->modificadores()->syncWithoutDetaching([$quesoExtra->id]);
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

        $bebidaIds = [];
        foreach ($bebidas as $item) {
            $p = $this->upsertProducto($item['nombre'], $item['precio'], TipoProducto::Simple, $categorias[$item['cat']]->id);
            $menuBirria->productos()->syncWithoutDetaching([$p->id => ['orden_display' => $orden++, 'activo' => true]]);
            $menuMolotes->productos()->syncWithoutDetaching([$p->id => ['orden_display' => $ordenMolote++, 'activo' => true]]);
            $catalogo[$item['nombre']] = $p;
            $bebidaIds[] = $p->id;
        }

        // 7. Combos (1 nivel plano: fijos + grupos elegibles)
        $registrarCombo = app(RegistrarComponentesComboAction::class);

        $paqueteFamiliar = $this->upsertProducto(
            'Paquete Familiar 6 Quesabirrias + 1/2L Consomé',
            '260.00',
            TipoProducto::Combo,
            $categorias['Promociones']->id,
        );
        $menuBirria->productos()->syncWithoutDetaching([$paqueteFamiliar->id => ['orden_display' => $orden++, 'activo' => true]]);
        $registrarCombo->execute(
            combo: $paqueteFamiliar,
            componentesFijos: [
                new ComboComponenteDTO($catalogo['Quesabirria Individual']->id, 6),
                new ComboComponenteDTO($catalogo['Consomé 1/2 Litro']->id, 1),
            ],
        );

        $comboPareja = $this->upsertProducto(
            'Combo Pareja Birriera',
            '210.00',
            TipoProducto::Combo,
            $categorias['Promociones']->id,
        );
        $menuBirria->productos()->syncWithoutDetaching([$comboPareja->id => ['orden_display' => $orden++, 'activo' => true]]);
        $registrarCombo->execute(
            combo: $comboPareja,
            componentesFijos: [
                new ComboComponenteDTO($catalogo['Orden de Quesabirrias']->id, 2),
                new ComboComponenteDTO($catalogo['Taco de Birria']->id, 1),
            ],
        );

        $comboSemana = $this->upsertProducto(
            'Combo Entre Semana',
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
                    opciones: array_map(fn (int $id): ComboGrupoOpcionDTO => new ComboGrupoOpcionDTO($id), $bebidaIds),
                ),
            ],
        );

        $trioMolotes = $this->upsertProducto(
            'Trío de Molotes',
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

    private function upsertProducto(string $nombre, string $precio, TipoProducto $tipo, int $categoriaId): Producto
    {
        $producto = Producto::query()->updateOrCreate(
            ['nombre' => $nombre],
            [
                'tipo' => $tipo,
                'precio_base_mxn' => $precio,
                'tasa_iva' => '0.0000',
                'activo' => true,
            ],
        );

        $producto->categorias()->syncWithoutDetaching([$categoriaId]);

        return $producto;
    }
}
