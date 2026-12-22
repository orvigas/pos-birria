<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Finanzas\Models\GastoCategoria;
use App\Modules\Finanzas\Models\GastoTipo;
use App\Modules\Finanzas\Models\MermaMotivo;
use App\Modules\Finanzas\Models\Periodicidad;
use App\Modules\Inventario\Actions\RegistrarMovimientoInventarioAction;
use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\InsumoCategoria;
use App\Modules\Inventario\Models\SaldoInventario;
use App\Modules\Inventario\Models\UnidadMedida;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CajaMovimiento;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Recetas\Actions\GuardarRecetaAction;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FinanzasBaseSeeder;
use Database\Seeders\InventarioBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanzasApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $gerente;

    private Usuario $cajero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->seed(InventarioBaseSeeder::class);
        $this->seed(FinanzasBaseSeeder::class);

        $this->gerente = Usuario::factory()->create();
        $this->gerente->assignRole('gerente');

        $this->cajero = Usuario::factory()->create();
        $this->cajero->assignRole('cajero');
    }

    public function test_cajero_recibe_403_y_catalogos_finanzas_soporta_weak_etag_304(): void
    {
        $this->actingAs($this->cajero, 'sanctum')
            ->getJson('/api/v1/finanzas/gastos')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json');

        $res = $this->actingAs($this->gerente, 'sanctum')
            ->getJson('/api/v1/finanzas/catalogos')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['merma_motivos', 'gasto_categorias', 'gasto_tipos', 'periodicidades', 'metodos_pago'],
                'links' => ['self', 'mermas', 'gastos'],
            ]);

        $etag = $res->headers->get('ETag');
        $this->assertIsString($etag);

        $this->actingAs($this->gerente, 'sanctum')
            ->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/finanzas/catalogos')
            ->assertNotModified();
    }

    public function test_merma_insumo_y_producto_simple_descuentan_inventario_y_calculan_costo_bcmath(): void
    {
        $cat = InsumoCategoria::query()->where('nombre', 'Ingrediente')->firstOrFail();
        $gramo = UnidadMedida::query()->where('codigo', 'g')->firstOrFail();
        $kilo = UnidadMedida::query()->where('codigo', 'kg')->firstOrFail();
        $motivo = MermaMotivo::query()->firstOrFail();

        $carne = Insumo::query()->create([
            'categoria_id' => $cat->id,
            'unidad_base_id' => $gramo->id,
            'nombre' => 'Carne Birria Finanzas',
            'costo_unitario_promedio_mxn' => '0.2000',
            'stock_minimo' => '1000.0000',
        ]);
        app(RegistrarMovimientoInventarioAction::class)->execute(
            $carne,
            TipoMovimientoInventario::EntradaCompra,
            '5000.0000',
            '0.2000',
        );

        $taco = Producto::query()->create([
            'sku' => 'FIN-TACO-01',
            'tipo' => TipoProducto::Simple,
            'nombre' => 'Taco Finanzas',
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $combo = Producto::query()->create([
            'sku' => 'FIN-COMBO-01',
            'tipo' => TipoProducto::Combo,
            'nombre' => 'Combo Finanzas',
            'precio_base_mxn' => '90.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);

        app(GuardarRecetaAction::class)->execute($taco, [
            ['insumo_id' => $carne->id, 'cantidad_base' => '100.0000'],
        ]);

        $this->actingAs($this->gerente, 'sanctum');

        // Merma de insumo: 0.5 kg = 500 g * $0.20 = $100.00
        $this->postJson('/api/v1/finanzas/mermas', [
            'tipo_origen' => 'insumo',
            'motivo_id' => $motivo->id,
            'insumo_id' => $carne->id,
            'unidad_id' => $kilo->id,
            'cantidad' => '0.5',
            'notas' => 'Recorte quemado',
        ])
            ->assertCreated()
            ->assertHeader('Location')
            ->assertJsonPath('data.costo_total_mxn', '100.00')
            ->assertJsonPath('data.tipo_origen', 'insumo')
            ->assertJsonStructure(['data' => ['links' => ['self', 'collection']]]);

        $this->assertSame('4500.0000', (string) SaldoInventario::query()->findOrFail($carne->id)->cantidad_actual);

        // Merma de combo -> 422
        $this->postJson('/api/v1/finanzas/mermas', [
            'tipo_origen' => 'producto',
            'motivo_id' => $motivo->id,
            'producto_id' => $combo->id,
            'cantidad' => 1,
        ])->assertStatus(422);

        // Merma de 2 tacos simples = 200 g * $0.20 = $40.00
        $this->postJson('/api/v1/finanzas/mermas', [
            'tipo_origen' => 'producto',
            'motivo_id' => $motivo->id,
            'producto_id' => $taco->id,
            'cantidad' => 2,
        ])
            ->assertCreated()
            ->assertJsonPath('data.costo_total_mxn', '40.00')
            ->assertJsonPath('data.tipo_origen', 'producto');

        $this->assertSame('4300.0000', (string) SaldoInventario::query()->findOrFail($carne->id)->cantidad_actual);

        $this->getJson('/api/v1/finanzas/mermas')
            ->assertOk()
            ->assertHeader('Link')
            ->assertJsonPath('meta.total_costo_mxn', '140.00');
    }

    public function test_gasto_pagado_de_caja_crea_retiro_y_protege_monto_y_eliminacion(): void
    {
        $cat = GastoCategoria::query()->where('nombre', 'Gas y combustible')->firstOrFail();
        $tipoVar = GastoTipo::query()->where('nombre', 'Variable')->firstOrFail();
        $unico = Periodicidad::query()->where('nombre', 'Único')->firstOrFail();
        $efectivo = MetodoPago::query()->where('es_efectivo', true)->firstOrFail();

        $horario = Horario::query()->create([
            'nombre' => 'Turno Finanzas',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '18:00:00',
            'activo' => true,
        ]);
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $this->gerente->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '1000.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        $this->actingAs($this->gerente, 'sanctum');

        $res = $this->postJson('/api/v1/finanzas/gastos', [
            'fecha' => now()->toDateString(),
            'concepto' => 'Compra de garrafón',
            'categoria_id' => $cat->id,
            'tipo_gasto_id' => $tipoVar->id,
            'periodicidad_id' => $unico->id,
            'metodo_pago_id' => $efectivo->id,
            'monto_mxn' => '65.50',
            'pagado_de_caja' => true,
            'turno_caja_id' => $turno->id,
        ])
            ->assertCreated()
            ->assertHeader('Location')
            ->assertJsonPath('data.pagado_de_caja', true)
            ->assertJsonPath('data.monto_mxn', '65.50')
            ->assertJsonStructure(['data' => ['links' => ['self', 'collection']]]);

        $gastoId = (int) $res->json('data.id');
        $movId = (int) $res->json('data.caja_movimiento_id');
        $this->assertGreaterThan(0, $movId);
        $this->assertSame('65.50', (string) CajaMovimiento::query()->findOrFail($movId)->monto_mxn);

        // No permite cambiar monto ni eliminar un gasto vinculado a retiro de caja
        $this->putJson("/api/v1/finanzas/gastos/{$gastoId}", ['monto_mxn' => '70.00'])->assertStatus(422);
        $this->deleteJson("/api/v1/finanzas/gastos/{$gastoId}")->assertStatus(422);

        // Gasto normal sin caja sí se puede editar y eliminar (soft delete)
        $gastoNormalId = (int) $this->postJson('/api/v1/finanzas/gastos', [
            'fecha' => now()->toDateString(),
            'concepto' => 'Renta local',
            'categoria_id' => $cat->id,
            'tipo_gasto_id' => $tipoVar->id,
            'periodicidad_id' => $unico->id,
            'metodo_pago_id' => $efectivo->id,
            'monto_mxn' => '5000.00',
            'pagado_de_caja' => false,
        ])->assertCreated()->json('data.id');

        $this->putJson("/api/v1/finanzas/gastos/{$gastoNormalId}", ['concepto' => 'Renta mes'])
            ->assertOk()
            ->assertJsonPath('data.concepto', 'Renta mes');
        $this->deleteJson("/api/v1/finanzas/gastos/{$gastoNormalId}")->assertNoContent();
    }
}
