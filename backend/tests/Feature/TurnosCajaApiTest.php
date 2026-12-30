<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Finanzas\Actions\RegistrarGastoAction;
use App\Modules\Finanzas\Models\GastoCategoria;
use App\Modules\Finanzas\Models\GastoTipo;
use App\Modules\Finanzas\Models\Periodicidad;
use App\Modules\Pos\Actions\CancelarOrdenAction;
use App\Modules\Pos\Actions\RegistrarPagosOrdenAction;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\MotivoCancelacion;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenPago;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TurnosCajaApiTest extends TestCase
{
    use RefreshDatabase;

    private Terminal $terminal;

    private Horario $horario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $this->horario = Horario::factory()->create(['nombre' => 'Fin de semana']);
    }

    public function test_ciclo_completo_turno_abrir_movimientos_arqueo_exacto_bcmath_y_cerrar(): void
    {
        $gerente = Usuario::factory()->conPin('4321')->create();
        $gerente->assignRole('gerente');
        $this->actingAs($gerente, 'sanctum');

        // 1. Abrir turno
        $abrir = $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/caja/turnos', [
                'terminal_id' => $this->terminal->id,
                'horario_id' => $this->horario->id,
                'fondo_inicial_mxn' => '500.10',
                'notas' => 'Apertura domingo',
            ]);

        $abrir->assertCreated()
            ->assertJsonPath('data.estado', EstadoTurnoCaja::Abierto->value)
            ->assertJsonPath('data.fondo_inicial_mxn', '500.10')
            ->assertJsonPath('data.resumen.efectivo_esperado_mxn', '500.10');

        $turnoId = (int) $abrir->json('data.id');

        // 2. Segundo turno abierto en la misma terminal retorna 409 Conflict
        $this->postJson('/api/v1/caja/turnos', [
            'terminal_id' => $this->terminal->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '100.00',
        ])->assertConflict();

        // 3. Registrar entrada y retiro (gerente directo sin PIN)
        $this->postJson("/api/v1/caja/turnos/{$turnoId}/movimientos", [
            'tipo' => 'entrada',
            'concepto' => 'Cambio morralla',
            'monto_mxn' => '200.20',
        ])->assertCreated();

        $this->postJson("/api/v1/caja/turnos/{$turnoId}/movimientos", [
            'tipo' => 'retiro',
            'concepto' => 'Pago hielo',
            'monto_mxn' => '50.05',
        ])->assertCreated();

        // 4. Consultar turno activo: 500.10 + 200.20 - 50.05 = 650.25 (exacto bcmath)
        $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->getJson('/api/v1/caja/turnos/activo')
            ->assertOk()
            ->assertJsonPath('data.resumen.total_entradas_mxn', '200.20')
            ->assertJsonPath('data.resumen.total_retiros_mxn', '50.05')
            ->assertJsonPath('data.resumen.efectivo_esperado_mxn', '650.25');

        // 5. Cerrar turno con arqueo: contado 640.00 -> diferencia -10.25
        $this->postJson("/api/v1/caja/turnos/{$turnoId}/cierre", [
            'efectivo_contado_cierre_mxn' => '640.00',
            'notas' => 'Faltante menor',
        ])->assertOk()
            ->assertJsonPath('data.estado', EstadoTurnoCaja::Cerrado->value)
            ->assertJsonPath('data.resumen.efectivo_esperado_mxn', '650.25')
            ->assertJsonPath('data.resumen.diferencia_mxn', '-10.25');

        // 6. Movimiento sobre turno cerrado falla con 409
        $this->postJson("/api/v1/caja/turnos/{$turnoId}/movimientos", [
            'tipo' => 'retiro',
            'concepto' => 'Tarde',
            'monto_mxn' => '10.00',
        ])->assertConflict();
    }

    public function test_cajero_requiere_pin_de_supervisor_para_registrar_movimiento_de_caja(): void
    {
        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');

        $gerente = Usuario::factory()->conPin('8899')->create();
        $gerente->assignRole('gerente');

        $this->actingAs($cajero, 'sanctum');

        $turnoId = (int) $this->postJson('/api/v1/caja/turnos', [
            'terminal_id' => $this->terminal->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '300.00',
        ])->assertCreated()->json('data.id');

        // Cajero sin PIN -> 403 Forbidden
        $this->postJson("/api/v1/caja/turnos/{$turnoId}/movimientos", [
            'tipo' => 'retiro',
            'concepto' => 'Compra tortillas',
            'monto_mxn' => '45.00',
        ])->assertForbidden();

        // Cajero con PIN de gerente -> 201 Created + auditado con autorizador
        $this->postJson("/api/v1/caja/turnos/{$turnoId}/movimientos", [
            'tipo' => 'retiro',
            'concepto' => 'Compra tortillas',
            'monto_mxn' => '45.00',
            'pin_autorizacion' => '8899',
        ])->assertCreated()
            ->assertJsonPath('data.concepto', 'Compra tortillas')
            ->assertJsonPath('data.monto_mxn', '45.00');

        $this->assertDatabaseHas('auditoria.audit_logs', [
            'modulo' => 'pos',
            'accion' => 'caja_movimiento',
            'usuario_id' => $cajero->id,
        ]);
    }

    public function test_resumen_tiempo_real_incluye_ventas_por_metodo_excluye_propinas_de_esperado_y_actualiza_caja_version(): void
    {
        $gerente = Usuario::factory()->conPin('4321')->create();
        $gerente->assignRole('gerente');
        $this->actingAs($gerente, 'sanctum');

        $turnoId = (int) $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/caja/turnos', [
                'terminal_id' => $this->terminal->id,
                'horario_id' => $this->horario->id,
                'fondo_inicial_mxn' => '500.00',
            ])->assertCreated()->json('data.id');

        $estadoCobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();
        $estadoCancelada = EstadoOrden::query()->where('codigo', 'CANCELADA')->firstOrFail();
        $canal = CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail();
        $efectivo = MetodoPago::query()->where('codigo', 'EFECTIVO')->firstOrFail();
        $tarjeta = MetodoPago::query()->where('codigo', 'TARJETA')->firstOrFail();
        $transferencia = MetodoPago::query()->where('codigo', 'TRANSFERENCIA')->firstOrFail();

        $ordenCobrada = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'TEST-RT-001',
            'turno_caja_id' => $turnoId,
            'canal_venta_id' => $canal->id,
            'estado_id' => $estadoCobrada->id,
            'usuario_id' => $gerente->id,
            'subtotal_mxn' => '350.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '350.00',
            'cobrado_en' => now(),
        ]);

        OrdenPago::query()->create([
            'orden_id' => $ordenCobrada->id,
            'metodo_pago_id' => $efectivo->id,
            'monto_mxn' => '150.25',
            'monto_recibido_mxn' => '200.00',
            'propina_mxn' => '25.50',
            'usuario_id' => $gerente->id,
        ]);
        OrdenPago::query()->create([
            'orden_id' => $ordenCobrada->id,
            'metodo_pago_id' => $tarjeta->id,
            'monto_mxn' => '120.00',
            'monto_recibido_mxn' => '120.00',
            'propina_mxn' => '0.00',
            'usuario_id' => $gerente->id,
        ]);
        OrdenPago::query()->create([
            'orden_id' => $ordenCobrada->id,
            'metodo_pago_id' => $transferencia->id,
            'monto_mxn' => '79.75',
            'monto_recibido_mxn' => '79.75',
            'propina_mxn' => '0.00',
            'usuario_id' => $gerente->id,
        ]);

        // Orden cancelada NO debe sumarse
        $ordenCancelada = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'TEST-RT-002',
            'turno_caja_id' => $turnoId,
            'canal_venta_id' => $canal->id,
            'estado_id' => $estadoCancelada->id,
            'usuario_id' => $gerente->id,
            'subtotal_mxn' => '999.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '999.00',
        ]);
        OrdenPago::query()->create([
            'orden_id' => $ordenCancelada->id,
            'metodo_pago_id' => $efectivo->id,
            'monto_mxn' => '999.00',
            'monto_recibido_mxn' => '999.00',
            'propina_mxn' => '50.00',
            'usuario_id' => $gerente->id,
        ]);

        // Entrada +100.00 y gasto pagado de caja -40.10
        $cajaVerAntes = PosAlertVersion::currentCaja($turnoId);
        $this->postJson("/api/v1/caja/turnos/{$turnoId}/movimientos", [
            'tipo' => 'entrada',
            'concepto' => 'Cambio',
            'monto_mxn' => '100.00',
        ])->assertCreated();
        $this->assertGreaterThan($cajaVerAntes, PosAlertVersion::currentCaja($turnoId));

        $cajaVerAntesGasto = PosAlertVersion::currentCaja($turnoId);
        app(RegistrarGastoAction::class)->execute(
            datos: [
                'fecha' => now('America/Mexico_City')->toDateString(),
                'concepto' => 'Hielo urgente',
                'categoria_id' => GastoCategoria::query()->firstOrFail()->id,
                'tipo_gasto_id' => GastoTipo::query()->firstOrFail()->id,
                'periodicidad_id' => Periodicidad::query()->firstOrFail()->id,
                'metodo_pago_id' => $efectivo->id,
                'monto_mxn' => '40.10',
            ],
            usuarioId: $gerente->id,
            pagadoDeCaja: true,
            turnoCajaId: $turnoId,
        );
        $this->assertGreaterThan($cajaVerAntesGasto, PosAlertVersion::currentCaja($turnoId));
        $this->assertDatabaseHas('auditoria.audit_logs', [
            'modulo' => 'pos',
            'accion' => 'caja_movimiento',
            'paso' => 'retiro',
            'usuario_id' => $gerente->id,
        ]);

        // efectivo_esperado = 500.00 + 150.25 + 100.00 - 40.10 = 710.15 (sin propinas 25.50)
        $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->getJson('/api/v1/caja/turnos/activo')
            ->assertOk()
            ->assertJsonPath('data.resumen.ventas_efectivo_mxn', '150.25')
            ->assertJsonPath('data.resumen.ventas_tarjeta_mxn', '120.00')
            ->assertJsonPath('data.resumen.ventas_transferencia_mxn', '79.75')
            ->assertJsonPath('data.resumen.propinas_efectivo_mxn', '25.50')
            ->assertJsonPath('data.resumen.total_entradas_mxn', '100.00')
            ->assertJsonPath('data.resumen.total_retiros_mxn', '40.10')
            ->assertJsonPath('data.resumen.efectivo_esperado_mxn', '710.15');

        // /api/v1/caja/turnos (index) usa batch sin N+1 y devuelve los mismos totales
        $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->getJson('/api/v1/caja/turnos')
            ->assertOk()
            ->assertJsonPath('data.0.resumen.ventas_efectivo_mxn', '150.25')
            ->assertJsonPath('data.0.resumen.efectivo_esperado_mxn', '710.15');

        // Alertas incluyen caja_version
        $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertOk()
            ->assertJsonPath('data.caja_version', PosAlertVersion::currentCaja($turnoId));

        // Usuario sin permisos de caja recibe 403 en movimientos()
        $sinPermiso = Usuario::factory()->create();
        $this->actingAs($sinPermiso, 'sanctum');
        $this->getJson("/api/v1/caja/turnos/{$turnoId}/movimientos")->assertForbidden();
        $this->getJson('/api/v1/caja/turnos/activo')->assertForbidden();
    }

    public function test_permisos_caja_etag_alertas_y_bump_en_pagos_y_cancelaciones_no_whatsapp(): void
    {
        $gerente = Usuario::factory()->conPin('4321')->create();
        $gerente->assignRole('gerente');
        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        $sinPermiso = Usuario::factory()->create();

        $this->actingAs($gerente, 'sanctum');
        $turnoId = (int) $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/caja/turnos', [
                'terminal_id' => $this->terminal->id,
                'horario_id' => $this->horario->id,
                'fondo_inicial_mxn' => '300.00',
            ])->assertCreated()->json('data.id');

        // ETag inicial de alertas
        $alertaInicial = $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertOk();
        $etagInicial = (string) $alertaInicial->headers->get('ETag');
        $this->assertStringContainsString('-cv0"', $etagInicial);

        // Con mismo ETag responde 304
        $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->withHeader('If-None-Match', $etagInicial)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertStatus(304);

        // Pago en orden PARA_LLEVAR (NO WhatsApp) incrementa caja_version e invalida ETag
        $estadoAbierta = EstadoOrden::query()->where('codigo', 'ABIERTA')->firstOrFail();
        $canal = CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail();
        $efectivo = MetodoPago::query()->where('codigo', 'EFECTIVO')->firstOrFail();

        $orden = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'TEST-NOWA-001',
            'turno_caja_id' => $turnoId,
            'canal_venta_id' => $canal->id,
            'estado_id' => $estadoAbierta->id,
            'usuario_id' => $gerente->id,
            'subtotal_mxn' => '100.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '100.00',
        ]);

        $cajaVerAntesPago = PosAlertVersion::currentCaja($turnoId);
        app(RegistrarPagosOrdenAction::class)->execute($gerente, $orden, [
            [
                'metodo_pago_id' => $efectivo->id,
                'monto_mxn' => '100.00',
                'monto_recibido_mxn' => '100.00',
            ],
        ]);
        $cajaVerDespuesPago = PosAlertVersion::currentCaja($turnoId);
        $this->assertGreaterThan($cajaVerAntesPago, $cajaVerDespuesPago);

        $alertaDespuesPago = $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->withHeader('If-None-Match', $etagInicial)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertOk()
            ->assertJsonPath('data.caja_version', $cajaVerDespuesPago);
        $this->assertNotSame($etagInicial, (string) $alertaDespuesPago->headers->get('ETag'));

        // Cancelación en orden PARA_LLEVAR (NO WhatsApp) incrementa caja_version
        $motivo = MotivoCancelacion::query()->firstOrFail();
        $cajaVerAntesCancel = PosAlertVersion::currentCaja($turnoId);
        app(CancelarOrdenAction::class)->execute(
            solicitante: $gerente,
            orden: $orden,
            motivoId: $motivo->id,
            pinAutorizacion: '4321',
            reingresaStock: false,
            detalle: 'Prueba cancelación',
        );
        $this->assertGreaterThan($cajaVerAntesCancel, PosAlertVersion::currentCaja($turnoId));

        // Permisos: cajero puede consultar catalogos-gasto, pero NO corregir horario del turno
        $otroHorario = Horario::factory()->create(['nombre' => 'Otro horario']);
        $this->actingAs($cajero, 'sanctum');
        $this->getJson('/api/v1/caja/catalogos-gasto')->assertOk();
        $this->patchJson("/api/v1/caja/turnos/{$turnoId}/horario", [
            'horario_id' => $otroHorario->id,
        ])->assertForbidden();

        // Usuario sin permisos recibe 403 en catalogos-gasto
        $this->actingAs($sinPermiso, 'sanctum');
        $this->getJson('/api/v1/caja/catalogos-gasto')->assertForbidden();
    }
}
