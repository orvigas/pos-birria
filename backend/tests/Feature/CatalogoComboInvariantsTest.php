<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Actions\RegistrarComponentesComboAction;
use App\Modules\Catalogo\DTOs\ComboComponenteDTO;
use App\Modules\Catalogo\DTOs\ComboGrupoDTO;
use App\Modules\Catalogo\DTOs\ComboGrupoOpcionDTO;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Producto;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CatalogoComboInvariantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_registra_componentes_fijos_y_grupos_elegibles_para_combo_valido(): void
    {
        $combo = Producto::factory()->combo()->create(['nombre' => 'Combo Mixto']);
        $taco = Producto::factory()->create(['nombre' => 'Taco Simple']);
        $coca = Producto::factory()->create(['nombre' => 'Coca Cola']);
        $agua = Producto::factory()->create(['nombre' => 'Agua Jamaica']);

        $action = app(RegistrarComponentesComboAction::class);
        $action->execute(
            combo: $combo,
            componentesFijos: [
                new ComboComponenteDTO(componenteProductoId: $taco->id, cantidad: 2),
            ],
            gruposElegibles: [
                new ComboGrupoDTO(
                    nombre: 'Bebida a elegir',
                    cantidadRequerida: 1,
                    ordenDisplay: 1,
                    opciones: [
                        new ComboGrupoOpcionDTO(productoId: $coca->id, precioExtraMxn: '0.00'),
                        new ComboGrupoOpcionDTO(productoId: $agua->id, precioExtraMxn: '5.00'),
                    ],
                ),
            ],
        );

        $combo->load(['componentesCombo', 'gruposCombo.opciones']);

        $this->assertCount(1, $combo->componentesCombo);
        $this->assertSame(2, $combo->componentesCombo->first()->pivot->cantidad);
        $this->assertCount(1, $combo->gruposCombo);
        $this->assertCount(2, $combo->gruposCombo->first()->opciones);
    }

    public function test_rechaza_combo_anidado_como_componente_fijo(): void
    {
        $comboPadre = Producto::factory()->combo()->create(['nombre' => 'Combo Padre']);
        $comboHijo = Producto::factory()->combo()->create(['nombre' => 'Combo Hijo']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('simple');

        app(RegistrarComponentesComboAction::class)->execute(
            combo: $comboPadre,
            componentesFijos: [
                new ComboComponenteDTO(componenteProductoId: $comboHijo->id, cantidad: 1),
            ],
        );
    }

    public function test_rechaza_producto_especial_en_grupo_elegible(): void
    {
        $combo = Producto::factory()->combo()->create(['nombre' => 'Combo Prueba']);
        $especial = Producto::factory()->create([
            'sku' => 'SYS-CUSTOM',
            'nombre' => 'Pedido Especial',
            'tipo' => TipoProducto::Especial,
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('simple');

        app(RegistrarComponentesComboAction::class)->execute(
            combo: $combo,
            gruposElegibles: [
                new ComboGrupoDTO(
                    nombre: 'Opción inválida',
                    cantidadRequerida: 1,
                    ordenDisplay: 1,
                    opciones: [
                        new ComboGrupoOpcionDTO(productoId: $especial->id),
                    ],
                ),
            ],
        );
    }

    public function test_rechaza_registrar_componentes_en_producto_que_no_es_combo(): void
    {
        $simple = Producto::factory()->create(['nombre' => 'Taco']);
        $otro = Producto::factory()->create(['nombre' => 'Consomé']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('combo');

        app(RegistrarComponentesComboAction::class)->execute(
            combo: $simple,
            componentesFijos: [
                new ComboComponenteDTO(componenteProductoId: $otro->id, cantidad: 1),
            ],
        );
    }
}
