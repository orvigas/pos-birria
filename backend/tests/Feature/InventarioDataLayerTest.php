<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Actions\RegistrarMovimientoInventarioAction;
use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Inventario\Enums\TipoOperacionOrigenPos;
use App\Modules\Inventario\Models\ConversionGlobal;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\InsumoCategoria;
use App\Modules\Inventario\Models\InsumoPresentacion;
use App\Modules\Inventario\Models\Proveedor;
use App\Modules\Inventario\Models\SaldoInventario;
use App\Modules\Inventario\Models\UnidadMedida;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\BirriaCatalogoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\InventarioBaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventarioDataLayerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->seed(InventarioBaseSeeder::class);
    }

    public function test_inventario_base_seeder_es_idempotente_y_crea_conversiones_si(): void
    {
        $this->seed(InventarioBaseSeeder::class);

        $this->assertSame(5, InsumoCategoria::query()->count());
        $this->assertSame(5, UnidadMedida::query()->count());
        $this->assertSame(4, ConversionGlobal::query()->count());

        $kg = UnidadMedida::query()->where('codigo', 'kg')->firstOrFail();
        $g = UnidadMedida::query()->where('codigo', 'g')->firstOrFail();
        $conv = ConversionGlobal::query()
            ->where('unidad_origen_id', $kg->id)
            ->where('unidad_destino_id', $g->id)
            ->firstOrFail();

        $this->assertSame('1000.000000', (string) $conv->factor);
    }

    public function test_grafo_5fn_insumo_presentacion_proveedor_y_saldos_bcmath(): void
    {
        $cat = InsumoCategoria::query()->where('nombre', 'Ingrediente')->firstOrFail();
        $gramo = UnidadMedida::query()->where('codigo', 'g')->firstOrFail();
        $kilo = UnidadMedida::query()->where('codigo', 'kg')->firstOrFail();

        $carne = Insumo::query()->create([
            'categoria_id' => $cat->id,
            'unidad_base_id' => $gramo->id,
            'nombre' => 'Chambarete de Res',
            'porcentaje_merma_estandar' => '18.50',
            'costo_unitario_promedio_mxn' => '0.1850',
            'stock_minimo' => '5000.0000',
        ]);

        InsumoPresentacion::query()->create([
            'insumo_id' => $carne->id,
            'nombre' => 'Bolsa 5 kg',
            'unidad_id' => $kilo->id,
            'factor_a_unidad_base' => '5000.000000',
        ]);

        $prov = Proveedor::query()->create(['nombre' => 'Carnicería Central', 'telefono' => '7351112233']);
        $carne->proveedores()->attach($prov->id, ['ultimo_costo_mxn' => '185.0000']);

        $action = app(RegistrarMovimientoInventarioAction::class);
        $action->execute($carne, TipoMovimientoInventario::EntradaCompra, '10000.0000', '0.1850');
        $action->execute($carne, TipoMovimientoInventario::SalidaMerma, '-250.5000', '0.1850');

        $saldo = SaldoInventario::query()->findOrFail($carne->id);
        $this->assertSame('9749.5000', (string) $saldo->cantidad_actual);
    }

    public function test_movimiento_origen_pos_garantiza_idempotencia_de_venta_y_reverso(): void
    {
        $this->seed(BirriaCatalogoSeeder::class);

        $cat = InsumoCategoria::query()->where('nombre', 'Ingrediente')->firstOrFail();
        $gramo = UnidadMedida::query()->where('codigo', 'g')->firstOrFail();
        $insumo = Insumo::query()->create([
            'categoria_id' => $cat->id,
            'unidad_base_id' => $gramo->id,
            'nombre' => 'Queso Oaxaca',
        ]);

        $usuario = Usuario::factory()->create();
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $horario = Horario::query()->firstOrFail();
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $usuario->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);
        $orden = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'ORD-INV-0001',
            'turno_caja_id' => $turno->id,
            'usuario_id' => $usuario->id,
            'canal_venta_id' => CanalVenta::query()->firstOrFail()->id,
            'estado_id' => EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail()->id,
            'subtotal_mxn' => '95.00',
            'total_mxn' => '95.00',
        ]);
        $item = OrdenItem::query()->create([
            'orden_id' => $orden->id,
            'producto_id' => Producto::query()->where('nombre', 'Orden de 3 Quesabirrias')->firstOrFail()->id,
            'nombre_snapshot' => 'Orden de Quesabirrias',
            'cantidad' => 1,
            'precio_unitario_mxn' => '95.00',
        ]);

        $action = app(RegistrarMovimientoInventarioAction::class);
        $action->execute($insumo, TipoMovimientoInventario::EntradaCompra, '1000.0000');

        // Descuento POS (venta)
        $action->execute(
            insumo: $insumo,
            tipo: TipoMovimientoInventario::SalidaVentaPos,
            cantidad: '-120.0000',
            ordenItemId: $item->id,
            tipoOperacionPos: TipoOperacionOrigenPos::Venta,
        );

        // Reverso de cancelación para el MISMO orden_item_id + insumo_id debe permitirse (tipo_operacion distinto)
        $action->execute(
            insumo: $insumo,
            tipo: TipoMovimientoInventario::ReversoCancelacionPos,
            cantidad: '120.0000',
            ordenItemId: $item->id,
            tipoOperacionPos: TipoOperacionOrigenPos::ReversoCancelacion,
        );

        $this->assertSame('1000.0000', (string) SaldoInventario::query()->findOrFail($insumo->id)->cantidad_actual);

        // Duplicar el descuento de venta para el mismo orden_item_id + insumo_id debe fallar por UNIQUE
        $this->expectException(QueryException::class);
        $action->execute(
            insumo: $insumo,
            tipo: TipoMovimientoInventario::SalidaVentaPos,
            cantidad: '-120.0000',
            ordenItemId: $item->id,
            tipoOperacionPos: TipoOperacionOrigenPos::Venta,
        );
    }

    public function test_check_constraint_rechaza_merma_mayor_a_99_99(): void
    {
        $cat = InsumoCategoria::query()->where('nombre', 'Ingrediente')->firstOrFail();
        $gramo = UnidadMedida::query()->where('codigo', 'g')->firstOrFail();

        $this->expectException(QueryException::class);
        Insumo::query()->create([
            'categoria_id' => $cat->id,
            'unidad_base_id' => $gramo->id,
            'nombre' => 'Insumo Inválido',
            'porcentaje_merma_estandar' => '100.00',
        ]);
    }
}
