<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TurnosCajaApiTest extends TestCase
{
    use RefreshDatabase;

    private Terminal $terminal;

    private Horario $horario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SeguridadBaseSeeder::class);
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
            ->postJson('/api/v1/caja/turnos/abrir', [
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
        $this->postJson('/api/v1/caja/turnos/abrir', [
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
            ->getJson('/api/v1/caja/turno-activo')
            ->assertOk()
            ->assertJsonPath('data.resumen.total_entradas_mxn', '200.20')
            ->assertJsonPath('data.resumen.total_retiros_mxn', '50.05')
            ->assertJsonPath('data.resumen.efectivo_esperado_mxn', '650.25');

        // 5. Cerrar turno con arqueo: contado 640.00 -> diferencia -10.25
        $this->postJson("/api/v1/caja/turnos/{$turnoId}/cerrar", [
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

        $turnoId = (int) $this->postJson('/api/v1/caja/turnos/abrir', [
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
}
