<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Actions\RegistrarMovimientoInventarioAction;
use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Inventario\Enums\TipoOperacionOrigenPos;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\InsumoCategoria;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\MovimientoOrigenPos;
use App\Modules\Inventario\Models\SaldoInventario;
use App\Modules\Inventario\Models\UnidadMedida;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OrdenItemComponente;
use App\Modules\Pos\Models\OrdenItemModificador;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Recetas\Actions\GuardarRecetaAction;
use App\Modules\Recetas\Actions\ProcesarOutboxInventarioAction;
use App\Modules\Recetas\Models\ModificadorInsumo;
use App\Modules\Recetas\Models\RecetaEmpaqueCanal;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\InventarioBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecetasYOutboxInventarioTest extends TestCase
{
    use RefreshDatabase;

    private Insumo $carne;

    private Insumo $queso;

    private Insumo $tortilla;

    private Insumo $contenedorIndividual;

    private Insumo $charolaCombo;

    private Producto $tacoSimple;

    private Producto $comboTresTacos;

    private Producto $productoEspecial;

    private Modificador $modQueso;

    private TurnoCaja $turno;

    private Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->seed(InventarioBaseSeeder::class);

        $catIng = InsumoCategoria::query()->where('nombre', 'Ingrediente')->firstOrFail();
        $catEmp = InsumoCategoria::query()->where('nombre', 'Embalaje')->firstOrFail();
        $gramo = UnidadMedida::query()->where('codigo', 'g')->firstOrFail();
        $pieza = UnidadMedida::query()->where('codigo', 'pza')->firstOrFail();

        $this->carne = Insumo::query()->create([
            'categoria_id' => $catIng->id,
            'unidad_base_id' => $gramo->id,
            'nombre' => 'Carne de Birria',
            'costo_unitario_promedio_mxn' => '0.2000',
            'stock_minimo' => '1000.0000',
        ]);
        $this->queso = Insumo::query()->create([
            'categoria_id' => $catIng->id,
            'unidad_base_id' => $gramo->id,
            'nombre' => 'Queso Oaxaca',
            'costo_unitario_promedio_mxn' => '0.1800',
            'stock_minimo' => '500.0000',
        ]);
        $this->tortilla = Insumo::query()->create([
            'categoria_id' => $catIng->id,
            'unidad_base_id' => $pieza->id,
            'nombre' => 'Tortilla de Maíz',
            'costo_unitario_promedio_mxn' => '1.0000',
            'stock_minimo' => '50.0000',
        ]);
        $this->contenedorIndividual = Insumo::query()->create([
            'categoria_id' => $catEmp->id,
            'unidad_base_id' => $pieza->id,
            'nombre' => 'Contenedor Individual',
            'costo_unitario_promedio_mxn' => '2.5000',
            'stock_minimo' => '20.0000',
        ]);
        $this->charolaCombo = Insumo::query()->create([
            'categoria_id' => $catEmp->id,
            'unidad_base_id' => $pieza->id,
            'nombre' => 'Charola Combo',
            'costo_unitario_promedio_mxn' => '4.0000',
            'stock_minimo' => '10.0000',
        ]);

        $this->tacoSimple = Producto::query()->create([
            'sku' => 'TEST-TACO-01',
            'tipo' => TipoProducto::Simple,
            'nombre' => 'Taco de Birria Test',
            'precio_base_mxn' => '30.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $this->comboTresTacos = Producto::query()->create([
            'sku' => 'TEST-COMBO-01',
            'tipo' => TipoProducto::Combo,
            'nombre' => 'Combo 3 Tacos Test',
            'precio_base_mxn' => '85.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $this->productoEspecial = Producto::query()->create([
            'sku' => 'TEST-ESP-01',
            'tipo' => TipoProducto::Especial,
            'nombre' => 'Pedido Especial Test',
            'precio_base_mxn' => '0.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);

        $this->modQueso = Modificador::query()->create([
            'nombre' => 'Queso Extra Test',
            'precio_extra_mxn' => '10.00',
            'activo' => true,
        ]);

        $this->usuario = Usuario::factory()->create();
        $terminal = Terminal::query()->firstOrFail();
        $horario = Horario::query()->create([
            'nombre' => 'Turno Prueba',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '18:00:00',
            'activo' => true,
        ]);

        $this->turno = TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $this->usuario->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);
    }

    public function test_guardar_receta_solo_admite_productos_simples_y_actualiza_idempotentemente(): void
    {
        $action = app(GuardarRecetaAction::class);

        // Rechaza combo
        try {
            $action->execute($this->comboTresTacos, [
                ['insumo_id' => $this->carne->id, 'cantidad_base' => '240.0000'],
            ]);
            $this->fail('Debió rechazar receta en producto combo.');
        } catch (DomainProblemException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('RECETA_SOLO_PRODUCTO_SIMPLE', $e->errorCode);
        }

        // Rechaza especial
        try {
            $action->execute($this->productoEspecial, [
                ['insumo_id' => $this->carne->id, 'cantidad_base' => '100.0000'],
            ]);
            $this->fail('Debió rechazar receta en producto especial.');
        } catch (DomainProblemException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('RECETA_SOLO_PRODUCTO_SIMPLE', $e->errorCode);
        }

        // Crea receta en producto simple
        $receta = $action->execute($this->tacoSimple, [
            ['insumo_id' => $this->carne->id, 'cantidad_base' => '80.0000'],
            ['insumo_id' => $this->tortilla->id, 'cantidad_base' => '2.0000'],
        ], '1.0000', 'Receta inicial');

        $this->assertCount(2, $receta->items);

        // Actualiza la misma receta activa sin violar índice único parcial
        $recetaActualizada = $action->execute($this->tacoSimple, [
            ['insumo_id' => $this->carne->id, 'cantidad_base' => '90.0000'],
        ], '1.0000', 'Receta ajustada');

        $this->assertSame($receta->id, $recetaActualizada->id);
        $this->assertCount(1, $recetaActualizada->items);
        $this->assertSame('90.0000', (string) $recetaActualizada->items->first()?->cantidad_base);
    }

    public function test_outbox_descuenta_stock_para_simple_modificador_combo_y_precedencia_de_empaque(): void
    {
        // Stock inicial
        $movAction = app(RegistrarMovimientoInventarioAction::class);
        $movAction->execute($this->carne, TipoMovimientoInventario::EntradaCompra, '5000.0000', '0.2000');
        $movAction->execute($this->queso, TipoMovimientoInventario::EntradaCompra, '1000.0000', '0.1800');
        $movAction->execute($this->tortilla, TipoMovimientoInventario::EntradaCompra, '100.0000', '1.0000');
        $movAction->execute($this->contenedorIndividual, TipoMovimientoInventario::EntradaCompra, '50.0000', '2.5000');
        $movAction->execute($this->charolaCombo, TipoMovimientoInventario::EntradaCompra, '20.0000', '4.0000');

        // Receta del taco simple
        app(GuardarRecetaAction::class)->execute($this->tacoSimple, [
            ['insumo_id' => $this->carne->id, 'cantidad_base' => '80.0000'],
            ['insumo_id' => $this->tortilla->id, 'cantidad_base' => '2.0000'],
        ]);

        // Insumo del modificador queso extra
        ModificadorInsumo::query()->create([
            'modificador_id' => $this->modQueso->id,
            'insumo_id' => $this->queso->id,
            'cantidad_base' => '30.0000',
        ]);

        $canalLlevar = CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail();

        // Empaque de taco simple para llevar: 1 contenedor individual
        RecetaEmpaqueCanal::query()->create([
            'producto_id' => $this->tacoSimple->id,
            'canal_venta_id' => $canalLlevar->id,
            'insumo_id' => $this->contenedorIndividual->id,
            'cantidad_base' => '1.0000',
        ]);

        // Empaque del combo para llevar: 1 charola combo (precedencia sobre empaque de componentes)
        RecetaEmpaqueCanal::query()->create([
            'producto_id' => $this->comboTresTacos->id,
            'canal_venta_id' => $canalLlevar->id,
            'insumo_id' => $this->charolaCombo->id,
            'cantidad_base' => '1.0000',
        ]);

        $estadoCobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();

        $orden = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'TEST-REC-001',
            'turno_caja_id' => $this->turno->id,
            'canal_venta_id' => $canalLlevar->id,
            'estado_id' => $estadoCobrada->id,
            'usuario_id' => $this->usuario->id,
            'subtotal_mxn' => '165.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '165.00',
            'cobrado_en' => now(),
        ]);

        // Ítem 1: 2 Tacos simples con Queso Extra
        $itemSimple = OrdenItem::query()->create([
            'orden_id' => $orden->id,
            'producto_id' => $this->tacoSimple->id,
            'nombre_snapshot' => $this->tacoSimple->nombre,
            'cantidad' => 2,
            'precio_unitario_mxn' => '30.00',
            'tasa_iva_snapshot' => '0.0000',
        ]);
        OrdenItemModificador::query()->create([
            'orden_item_id' => $itemSimple->id,
            'modificador_id' => $this->modQueso->id,
            'nombre_snapshot' => $this->modQueso->nombre,
            'precio_extra_mxn' => '10.00',
        ]);

        // Ítem 2: 1 Combo 3 Tacos (descompuesto en 3 x Taco simple)
        $itemCombo = OrdenItem::query()->create([
            'orden_id' => $orden->id,
            'producto_id' => $this->comboTresTacos->id,
            'nombre_snapshot' => $this->comboTresTacos->nombre,
            'cantidad' => 1,
            'precio_unitario_mxn' => '85.00',
            'tasa_iva_snapshot' => '0.0000',
        ]);
        OrdenItemComponente::query()->create([
            'orden_item_id' => $itemCombo->id,
            'componente_producto_id' => $this->tacoSimple->id,
            'nombre_snapshot' => $this->tacoSimple->nombre,
            'cantidad' => 3,
            'precio_extra_total_mxn' => '0.00',
        ]);

        $evento = OutboxEvent::query()->create([
            'event_type' => 'pos.orden.cobrada',
            'aggregate_id' => $orden->id,
            'correlation_id' => (string) Str::uuid(),
            'payload' => ['orden_id' => $orden->id, 'folio' => $orden->folio],
        ]);

        // Ejecutar comando Artisan
        $this->artisan('pos:procesar-outbox-inventario')
            ->assertSuccessful();

        $evento->refresh();
        $this->assertNotNull($evento->procesado_en);

        // Verificar saldos exactos bcmath
        $this->assertSame('4600.0000', (string) SaldoInventario::query()->findOrFail($this->carne->id)->cantidad_actual);
        $this->assertSame('90.0000', (string) SaldoInventario::query()->findOrFail($this->tortilla->id)->cantidad_actual);
        $this->assertSame('940.0000', (string) SaldoInventario::query()->findOrFail($this->queso->id)->cantidad_actual);
        $this->assertSame('48.0000', (string) SaldoInventario::query()->findOrFail($this->contenedorIndividual->id)->cantidad_actual);
        $this->assertSame('19.0000', (string) SaldoInventario::query()->findOrFail($this->charolaCombo->id)->cantidad_actual);

        // Idempotencia estricta: incluso si llega un segundo evento duplicado para la misma orden, NO vuelve a descontar
        OutboxEvent::query()->create([
            'event_type' => 'pos.orden.cobrada',
            'aggregate_id' => $orden->id,
            'correlation_id' => (string) Str::uuid(),
            'payload' => ['orden_id' => $orden->id, 'folio' => $orden->folio],
        ]);

        $procesados = app(ProcesarOutboxInventarioAction::class)->execute();
        $this->assertSame(1, $procesados);

        $this->assertSame('4600.0000', (string) SaldoInventario::query()->findOrFail($this->carne->id)->cantidad_actual);
        $this->assertSame('19.0000', (string) SaldoInventario::query()->findOrFail($this->charolaCombo->id)->cantidad_actual);
    }

    public function test_outbox_reversa_stock_en_cancelacion_solo_cuando_reingresa_stock_es_true(): void
    {
        $movAction = app(RegistrarMovimientoInventarioAction::class);
        $movAction->execute($this->carne, TipoMovimientoInventario::EntradaCompra, '1000.0000', '0.2000');

        app(GuardarRecetaAction::class)->execute($this->tacoSimple, [
            ['insumo_id' => $this->carne->id, 'cantidad_base' => '80.0000'],
        ]);

        $canalMesa = CanalVenta::query()->where('codigo', 'MESA')->firstOrFail();
        $estadoCobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();

        // Orden 1: se cobra (2 tacos = -160g) y se cancela ítem con reingresa_stock = true
        $orden1 = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'TEST-REV-001',
            'turno_caja_id' => $this->turno->id,
            'canal_venta_id' => $canalMesa->id,
            'estado_id' => $estadoCobrada->id,
            'usuario_id' => $this->usuario->id,
            'subtotal_mxn' => '60.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '60.00',
            'cobrado_en' => now(),
        ]);
        $item1 = OrdenItem::query()->create([
            'orden_id' => $orden1->id,
            'producto_id' => $this->tacoSimple->id,
            'nombre_snapshot' => $this->tacoSimple->nombre,
            'cantidad' => 2,
            'precio_unitario_mxn' => '30.00',
            'tasa_iva_snapshot' => '0.0000',
        ]);

        OutboxEvent::query()->create([
            'event_type' => 'pos.orden.cobrada',
            'aggregate_id' => $orden1->id,
            'correlation_id' => (string) Str::uuid(),
            'payload' => ['orden_id' => $orden1->id, 'folio' => $orden1->folio],
        ]);

        $outboxAction = app(ProcesarOutboxInventarioAction::class);
        $outboxAction->execute();

        $this->assertSame('840.0000', (string) SaldoInventario::query()->findOrFail($this->carne->id)->cantidad_actual);

        // Cancelación con reingresa_stock = true
        OutboxEvent::query()->create([
            'event_type' => 'pos.orden_item.cancelado',
            'aggregate_id' => $item1->id,
            'correlation_id' => (string) Str::uuid(),
            'payload' => [
                'orden_id' => $orden1->id,
                'orden_item_id' => $item1->id,
                'reingresa_stock' => true,
                'autorizado_por_id' => $this->usuario->id,
            ],
        ]);
        $outboxAction->execute();

        $this->assertSame('1000.0000', (string) SaldoInventario::query()->findOrFail($this->carne->id)->cantidad_actual);
        $this->assertTrue(
            MovimientoOrigenPos::query()
                ->where('orden_item_id', $item1->id)
                ->where('insumo_id', $this->carne->id)
                ->where('tipo_operacion', TipoOperacionOrigenPos::ReversoCancelacion)
                ->exists()
        );

        // Orden 2: se cobra (1 taco = -80g) y se cancela orden con reingresa_stock = false (ya se preparó)
        $orden2 = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'TEST-REV-002',
            'turno_caja_id' => $this->turno->id,
            'canal_venta_id' => $canalMesa->id,
            'estado_id' => $estadoCobrada->id,
            'usuario_id' => $this->usuario->id,
            'subtotal_mxn' => '30.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '30.00',
            'cobrado_en' => now(),
        ]);
        OrdenItem::query()->create([
            'orden_id' => $orden2->id,
            'producto_id' => $this->tacoSimple->id,
            'nombre_snapshot' => $this->tacoSimple->nombre,
            'cantidad' => 1,
            'precio_unitario_mxn' => '30.00',
            'tasa_iva_snapshot' => '0.0000',
        ]);

        OutboxEvent::query()->create([
            'event_type' => 'pos.orden.cobrada',
            'aggregate_id' => $orden2->id,
            'correlation_id' => (string) Str::uuid(),
            'payload' => ['orden_id' => $orden2->id, 'folio' => $orden2->folio],
        ]);
        $outboxAction->execute();

        $this->assertSame('920.0000', (string) SaldoInventario::query()->findOrFail($this->carne->id)->cantidad_actual);

        OutboxEvent::query()->create([
            'event_type' => 'pos.orden.cancelada',
            'aggregate_id' => $orden2->id,
            'correlation_id' => (string) Str::uuid(),
            'payload' => [
                'orden_id' => $orden2->id,
                'folio' => $orden2->folio,
                'reingresa_stock' => false,
                'autorizado_por_id' => $this->usuario->id,
            ],
        ]);
        $outboxAction->execute();

        // Stock sigue en 920.0000 porque reingresa_stock = false
        $this->assertSame('920.0000', (string) SaldoInventario::query()->findOrFail($this->carne->id)->cantidad_actual);
        $this->assertSame(
            1,
            MovimientoInventario::query()->where('tipo', TipoMovimientoInventario::ReversoCancelacionPos)->count()
        );
    }
}
