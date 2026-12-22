<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Models\InsumoCategoria;
use App\Modules\Inventario\Models\UnidadMedida;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\InventarioBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventarioYRecetasApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $gerente;

    private Usuario $cajero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->seed(InventarioBaseSeeder::class);

        $this->gerente = Usuario::factory()->create();
        $this->gerente->assignRole('gerente');

        $this->cajero = Usuario::factory()->create();
        $this->cajero->assignRole('cajero');
    }

    public function test_cajero_recibe_403_rfc9457_y_catalogos_soporta_weak_etag_304(): void
    {
        $this->actingAs($this->cajero, 'sanctum')
            ->getJson('/api/v1/inventario/insumos')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json');

        $res = $this->actingAs($this->gerente, 'sanctum')
            ->getJson('/api/v1/inventario/catalogos')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['categorias', 'unidades', 'conversiones', 'proveedores'],
                'links' => ['self', 'insumos'],
            ]);

        $etag = $res->headers->get('ETag');
        $this->assertIsString($etag);
        $this->assertStringStartsWith('W/"', $etag);

        $this->actingAs($this->gerente, 'sanctum')
            ->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/inventario/catalogos')
            ->assertNotModified();
    }

    public function test_crud_insumos_paginacion_dual_hateoas_conversion_si_y_promedio_ponderado(): void
    {
        $cat = InsumoCategoria::query()->where('nombre', 'Ingrediente')->firstOrFail();
        $gramo = UnidadMedida::query()->where('codigo', 'g')->firstOrFail();
        $kilo = UnidadMedida::query()->where('codigo', 'kg')->firstOrFail();

        $this->actingAs($this->gerente, 'sanctum');

        // POST 201 Created + Location + HATEOAS links
        $creado = $this->postJson('/api/v1/inventario/insumos', [
            'categoria_id' => $cat->id,
            'unidad_base_id' => $gramo->id,
            'nombre' => 'Chambarete Res API',
            'porcentaje_merma_estandar' => '15.00',
            'costo_unitario_promedio_mxn' => '0.0000',
            'stock_minimo' => '1500.0000',
        ]);

        $creado->assertCreated()
            ->assertHeader('Location')
            ->assertJsonPath('data.nombre', 'Chambarete Res API')
            ->assertJsonPath('data.saldo_actual', '0.0000')
            ->assertJsonPath('data.stock_bajo', true)
            ->assertJsonStructure([
                'data' => [
                    'links' => ['self', 'collection', 'movimientos', 'registrar_movimiento'],
                ],
            ]);

        $insumoId = (int) $creado->json('data.id');

        // Entrada compra 1: 2 kg a $200/kg -> 2000 g a $0.2000/g
        $this->postJson("/api/v1/inventario/insumos/{$insumoId}/movimientos", [
            'tipo' => 'entrada_compra',
            'cantidad' => '2',
            'unidad_id' => $kilo->id,
            'costo_unitario_mxn' => '200.00',
            'notas' => 'Compra inicial carnicería',
        ])
            ->assertCreated()
            ->assertHeader('Location')
            ->assertJsonPath('data.cantidad', '2000.0000')
            ->assertJsonPath('data.costo_unitario_mxn', '0.2000')
            ->assertJsonPath('meta.insumo.saldo_actual', '2000.0000')
            ->assertJsonPath('meta.insumo.costo_unitario_promedio_mxn', '0.2000')
            ->assertJsonPath('meta.insumo.stock_bajo', false);

        // Entrada compra 2: 2 kg a $240/kg -> 2000 g a $0.2400/g => promedio ponderado = $0.2200/g
        $this->postJson("/api/v1/inventario/insumos/{$insumoId}/movimientos", [
            'tipo' => 'entrada_compra',
            'cantidad' => '2',
            'unidad_id' => $kilo->id,
            'costo_unitario_mxn' => '240.00',
        ])
            ->assertCreated()
            ->assertJsonPath('meta.insumo.saldo_actual', '4000.0000')
            ->assertJsonPath('meta.insumo.costo_unitario_promedio_mxn', '0.2200');

        // Ajuste sin notas -> 422 RFC 9457
        $this->postJson("/api/v1/inventario/insumos/{$insumoId}/movimientos", [
            'tipo' => 'ajuste',
            'cantidad' => '-100',
        ])->assertStatus(422);

        // Ajuste con notas -> 201
        $this->postJson("/api/v1/inventario/insumos/{$insumoId}/movimientos", [
            'tipo' => 'ajuste',
            'cantidad' => '-100',
            'notas' => 'Conteo físico cierre',
        ])
            ->assertCreated()
            ->assertJsonPath('meta.insumo.saldo_actual', '3900.0000');

        // Paginación offset + cabecera Link RFC 8288
        $this->getJson('/api/v1/inventario/insumos?per_page=10')
            ->assertOk()
            ->assertHeader('Link')
            ->assertJsonPath('meta.total', 1);

        // Paginación cursor en kardex
        $this->getJson("/api/v1/inventario/insumos/{$insumoId}/movimientos?cursor=&per_page=2")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['links' => ['prev', 'next'], 'meta' => ['per_page', 'next_cursor']]);
    }

    public function test_api_recetas_costeo_bcmath_empaques_y_modificadores(): void
    {
        $cat = InsumoCategoria::query()->where('nombre', 'Ingrediente')->firstOrFail();
        $catEmp = InsumoCategoria::query()->where('nombre', 'Embalaje')->firstOrFail();
        $gramo = UnidadMedida::query()->where('codigo', 'g')->firstOrFail();
        $pza = UnidadMedida::query()->where('codigo', 'pza')->firstOrFail();

        $this->actingAs($this->gerente, 'sanctum');

        $carneId = (int) $this->postJson('/api/v1/inventario/insumos', [
            'categoria_id' => $cat->id,
            'unidad_base_id' => $gramo->id,
            'nombre' => 'Birria Cocida API',
            'costo_unitario_promedio_mxn' => '0.2500',
        ])->assertCreated()->json('data.id');

        $bolsaId = (int) $this->postJson('/api/v1/inventario/insumos', [
            'categoria_id' => $catEmp->id,
            'unidad_base_id' => $pza->id,
            'nombre' => 'Contenedor API',
            'costo_unitario_promedio_mxn' => '2.5000',
        ])->assertCreated()->json('data.id');

        $taco = Producto::query()->create([
            'sku' => 'API-TACO-01',
            'tipo' => TipoProducto::Simple,
            'nombre' => 'Taco Birria API',
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);

        $combo = Producto::query()->create([
            'sku' => 'API-COMBO-01',
            'tipo' => TipoProducto::Combo,
            'nombre' => 'Combo API',
            'precio_base_mxn' => '90.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);

        // Combo rechazado en receta directa
        $this->putJson("/api/v1/recetas/productos/{$combo->id}", [
            'items' => [['insumo_id' => $carneId, 'cantidad_base' => '100']],
        ])->assertStatus(422);

        // Simple guardado: 80 g * $0.25 = $20.00 costo -> margen $15.00 (42.85%)
        $this->putJson("/api/v1/recetas/productos/{$taco->id}", [
            'rendimiento_porciones' => '1',
            'notas' => 'Receta estándar',
            'items' => [
                ['insumo_id' => $carneId, 'cantidad_base' => '80'],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.costeo.costo_porcion_mxn', '20.00')
            ->assertJsonPath('data.costeo.margen_estimado_mxn', '15.00')
            ->assertJsonStructure(['data' => ['links' => ['self', 'guardar', 'empaques', 'producto']]]);

        // Empaque por canal (sí permitido en combo y en simple)
        $canalLlevar = CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail();
        $this->putJson("/api/v1/recetas/empaques/{$combo->id}", [
            'empaques' => [
                ['canal_venta_id' => $canalLlevar->id, 'insumo_id' => $bolsaId, 'cantidad_base' => '1'],
            ],
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data.empaques')
            ->assertJsonPath('data.empaques.0.insumo_nombre', 'Contenedor API');

        // Modificador insumos
        $mod = Modificador::query()->create([
            'nombre' => 'Extra Carne API',
            'precio_extra_mxn' => '15.00',
            'activo' => true,
        ]);

        $this->putJson("/api/v1/recetas/modificadores/{$mod->id}", [
            'insumos' => [
                ['insumo_id' => $carneId, 'cantidad_base' => '40'],
            ],
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data.insumos')
            ->assertJsonPath('data.insumos.0.cantidad_base', '40.0000');
    }
}
