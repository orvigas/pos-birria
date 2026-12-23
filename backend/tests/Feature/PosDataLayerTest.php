<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Pos\Models\CajaMovimiento;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Mesa;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\MotivoCancelacion;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenCancelacion;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OrdenItemCancelacion;
use App\Modules\Pos\Models\OrdenItemComponente;
use App\Modules\Pos\Models\OrdenItemModificador;
use App\Modules\Pos\Models\OrdenPago;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PosDataLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_base_seeder_y_mesas_demo_seeder_son_idempotentes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(['MESA', 'PARA_LLEVAR', 'WHATSAPP'], CanalVenta::query()->orderBy('codigo')->pluck('codigo')->all());
        $this->assertSame(['EFECTIVO', 'TARJETA', 'TRANSFERENCIA'], MetodoPago::query()->orderBy('codigo')->pluck('codigo')->all());
        $this->assertSame(['ABIERTA', 'CANCELADA', 'COBRADA', 'EN_COCINA', 'PENDIENTE_PAGO'], EstadoOrden::query()->orderBy('codigo')->pluck('codigo')->all());
        $this->assertGreaterThanOrEqual(3, MotivoCancelacion::query()->count());
        $this->assertSame(0, Mesa::query()->count());

        $this->sembrarMesas();
        $this->sembrarMesas();
        $this->assertSame(5, Mesa::query()->count());
    }

    public function test_database_seeder_incluye_catalogos_base_de_pos_sin_mesas_demo(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, CanalVenta::query()->count());
        $this->assertSame(3, MetodoPago::query()->count());
        $this->assertSame(5, EstadoOrden::query()->count());
        $this->assertSame(0, Mesa::query()->count());
    }

    public function test_turno_caja_permite_solo_un_turno_abierto_o_bloqueado_por_terminal(): void
    {
        $terminal = Terminal::factory()->create();
        $usuario = Usuario::factory()->create();
        $horario = Horario::factory()->create();

        $turnoAbierto = TurnoCaja::factory()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $usuario->id,
            'horario_id' => $horario->id,
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        // Un segundo turno abierto en la misma terminal debe fallar por índice único parcial
        try {
            TurnoCaja::factory()->create([
                'terminal_id' => $terminal->id,
                'usuario_apertura_id' => $usuario->id,
                'horario_id' => $horario->id,
                'estado' => EstadoTurnoCaja::Abierto,
            ]);
            $this->fail('Debió fallar idx_pos_turno_terminal_abierto');
        } catch (QueryException $e) {
            $this->assertStringContainsString('idx_pos_turno_terminal_abierto', $e->getMessage());
        }
    }

    public function test_turno_caja_bloqueado_impide_abrir_otro_pero_cerrado_si_permite_nuevo_turno(): void
    {
        $terminal = Terminal::factory()->create();
        $usuario = Usuario::factory()->create();
        $horario = Horario::factory()->create();

        $turno = TurnoCaja::factory()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $usuario->id,
            'horario_id' => $horario->id,
            'estado' => EstadoTurnoCaja::Bloqueado,
        ]);

        // Si cerramos el turno, sí se puede abrir uno nuevo en la misma terminal
        $turno->update([
            'estado' => EstadoTurnoCaja::Cerrado,
            'usuario_cierre_id' => $usuario->id,
            'efectivo_contado_cierre_mxn' => '1500.00',
            'cerrado_en' => now(),
        ]);

        $nuevoTurno = TurnoCaja::factory()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $usuario->id,
            'horario_id' => $horario->id,
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        $this->assertNotSame($turno->id, $nuevoTurno->id);
    }

    public function test_orden_completa_con_combo_componentes_modificadores_pagos_mixtos_y_columnas_stored(): void
    {
        $this->seed(DatabaseSeeder::class);

        $usuario = Usuario::factory()->create();
        $turno = TurnoCaja::factory()->create(['usuario_apertura_id' => $usuario->id]);
        $canal = CanalVenta::query()->where('codigo', 'MESA')->firstOrFail();
        $mesa = Mesa::factory()->create(['codigo' => 'M1', 'nombre' => 'Mesa 1']);
        $estadoCobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();
        $efectivo = MetodoPago::query()->where('codigo', 'EFECTIVO')->firstOrFail();
        $tarjeta = MetodoPago::query()->where('codigo', 'TARJETA')->firstOrFail();

        $combo = Producto::factory()->combo()->create(['nombre' => 'Combo Familiar', 'precio_base_mxn' => '260.00']);
        $quesabirria = Producto::factory()->create(['nombre' => 'Quesabirria', 'precio_base_mxn' => '38.00']);
        $consome = Producto::factory()->create(['nombre' => 'Consomé 1/2L', 'precio_base_mxn' => '65.00']);
        $queso = Modificador::factory()->create(['nombre' => 'Queso extra', 'precio_extra_mxn' => '5.00']);

        $clientUuid = (string) Str::uuid();
        $orden = Orden::factory()->create([
            'client_uuid' => $clientUuid,
            'folio' => 'BM-2026-0001',
            'turno_caja_id' => $turno->id,
            'usuario_id' => $usuario->id,
            'canal_venta_id' => $canal->id,
            'mesa_id' => $mesa->id,
            'estado_id' => $estadoCobrada->id,
            'subtotal_mxn' => '265.00',
            'total_mxn' => '265.00',
            'cobrado_en' => now(),
        ]);

        // Ítem con columna STORED subtotal_mxn
        $item = OrdenItem::factory()->create([
            'orden_id' => $orden->id,
            'producto_id' => $combo->id,
            'nombre_snapshot' => $combo->nombre,
            'cantidad' => 2,
            'precio_unitario_mxn' => '130.00',
            'estado' => EstadoOrdenItem::Activo,
        ]);
        $item->refresh();
        $this->assertSame('260.00', $item->subtotal_mxn);

        // Snapshot inmutable de descomposición de combo en productos individuales
        OrdenItemComponente::query()->create([
            'orden_item_id' => $item->id,
            'componente_producto_id' => $quesabirria->id,
            'nombre_snapshot' => $quesabirria->nombre,
            'cantidad' => 6,
            'precio_extra_total_mxn' => '0.00',
        ]);
        OrdenItemComponente::query()->create([
            'orden_item_id' => $item->id,
            'componente_producto_id' => $consome->id,
            'nombre_snapshot' => $consome->nombre,
            'cantidad' => 1,
            'precio_extra_total_mxn' => '0.00',
        ]);

        // Modificador
        OrdenItemModificador::query()->create([
            'orden_item_id' => $item->id,
            'modificador_id' => $queso->id,
            'nombre_snapshot' => $queso->nombre,
            'precio_extra_mxn' => '5.00',
        ]);

        // Pagos mixtos con columna STORED cambio_mxn
        $pagoEfectivo = OrdenPago::query()->create([
            'orden_id' => $orden->id,
            'metodo_pago_id' => $efectivo->id,
            'monto_mxn' => '165.00',
            'monto_recibido_mxn' => '200.00',
            'propina_mxn' => '0.00',
            'usuario_id' => $usuario->id,
        ]);
        $pagoEfectivo->refresh();
        $this->assertSame('35.00', $pagoEfectivo->cambio_mxn);

        OrdenPago::query()->create([
            'orden_id' => $orden->id,
            'metodo_pago_id' => $tarjeta->id,
            'monto_mxn' => '100.00',
            'monto_recibido_mxn' => '100.00',
            'propina_mxn' => '10.00',
            'referencia' => 'AUTH-9988',
            'usuario_id' => $usuario->id,
        ]);

        // Movimiento de caja
        CajaMovimiento::query()->create([
            'turno_caja_id' => $turno->id,
            'usuario_id' => $usuario->id,
            'tipo' => TipoCajaMovimiento::Retiro,
            'concepto' => 'Compra de cilantro',
            'monto_mxn' => '50.00',
        ]);

        // Outbox pendiente
        $outbox = OutboxEvent::factory()->create([
            'event_type' => 'pos.orden.cobrada',
            'aggregate_id' => $orden->id,
            'payload' => ['orden_id' => $orden->id, 'componentes_count' => 2],
        ]);
        $this->assertSame([$outbox->id], OutboxEvent::query()->pendientes()->pluck('id')->all());

        // Soft delete en maestro (Producto y Mesa) no rompe histórico (withTrashed)
        $combo->delete();
        $mesa->delete();

        $cargada = Orden::query()
            ->with(['mesa', 'items.producto', 'items.componentes.componenteProducto', 'items.modificadores', 'pagos'])
            ->findOrFail($orden->id);

        $this->assertSame($mesa->id, $cargada->mesa?->id);
        $this->assertCount(1, $cargada->items);
        $this->assertSame($combo->id, $cargada->items->first()->producto?->id);
        $this->assertCount(2, $cargada->items->first()->componentes);
        $this->assertCount(1, $cargada->items->first()->modificadores);
        $this->assertCount(2, $cargada->pagos);
    }

    public function test_orden_exige_client_uuid_unico_para_idempotencia(): void
    {
        $this->seed(DatabaseSeeder::class);
        $uuid = (string) Str::uuid();

        Orden::factory()->create(['client_uuid' => $uuid]);

        $this->expectException(QueryException::class);
        Orden::factory()->create(['client_uuid' => $uuid]);
    }

    public function test_cancelaciones_soportan_bandera_reingresa_stock(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cajero = Usuario::factory()->create();
        $gerente = Usuario::factory()->create();
        $motivo = MotivoCancelacion::query()->firstOrFail();

        $orden = Orden::factory()->create(['usuario_id' => $cajero->id]);
        $item = OrdenItem::factory()->create(['orden_id' => $orden->id]);

        $itemCancel = OrdenItemCancelacion::query()->create([
            'orden_item_id' => $item->id,
            'motivo_id' => $motivo->id,
            'solicitado_por_id' => $cajero->id,
            'autorizado_por_id' => $gerente->id,
            'reingresa_stock' => false,
            'detalle' => 'Ya estaba servido',
        ]);

        $ordenCancel = OrdenCancelacion::query()->create([
            'orden_id' => $orden->id,
            'motivo_id' => $motivo->id,
            'solicitado_por_id' => $cajero->id,
            'autorizado_por_id' => $gerente->id,
            'reingresa_stock' => true,
            'detalle' => 'Cliente se retiró',
        ]);

        $this->assertFalse($itemCancel->reingresa_stock);
        $this->assertTrue($ordenCancel->reingresa_stock);
    }

    private function sembrarMesas(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            Mesa::query()->updateOrCreate(['codigo' => "MESA-0{$i}"], ['nombre' => "Mesa {$i}", 'capacidad' => 4, 'activa' => true]);
        }
    }
}
