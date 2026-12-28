<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Finanzas\Actions\GenerarReporteCsvAction;
use App\Modules\Finanzas\Actions\GenerarResumenFinancieroAction;
use App\Modules\Finanzas\Models\Gasto;
use App\Modules\Finanzas\Models\GastoCajaMovimiento;
use App\Modules\Finanzas\Models\GastoCategoria;
use App\Modules\Finanzas\Models\GastoTipo;
use App\Modules\Finanzas\Models\Periodicidad;
use App\Modules\Pos\Actions\ActualizarEstadoOperativoOrdenAction;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Pos\Models\CajaMovimiento;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenContactoWhatsapp;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class Tkt048ProteccionDatosGastosEntregaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $cajero;

    private Usuario $gerente;

    private Terminal $terminal;

    private Horario $horario;

    private TurnoCaja $turno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->cajero = Usuario::factory()->create();
        $this->cajero->assignRole('cajero');

        $this->gerente = Usuario::factory()->conPin('4321')->create();
        $this->gerente->assignRole('gerente');

        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $this->horario = Horario::query()->first() ?? Horario::factory()->create(['nombre' => 'Mañana']);

        $this->turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => '2026-12-27 08:00:00-06:00',
        ]);
    }

    public function test_zona_horaria_app_y_reportes_despues_de_18_00_cst(): void
    {
        $this->assertSame('America/Mexico_City', config('app.timezone'));

        $canal = CanalVenta::query()->firstOrFail();
        $estadoCobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();

        // 20:00 CST del 2026-12-27 = 02:00 UTC del 2026-12-28
        $orden = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'BM-TZ-001',
            'turno_caja_id' => $this->turno->id,
            'canal_venta_id' => $canal->id,
            'estado_id' => $estadoCobrada->id,
            'estado_operativo' => Orden::OPERATIVO_ENTREGADA,
            'usuario_id' => $this->cajero->id,
            'subtotal_mxn' => '180.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '180.00',
            'cobrado_en' => '2026-12-27 20:00:00-06:00',
        ]);

        /** @var GenerarResumenFinancieroAction $resumenAction */
        $resumenAction = app(GenerarResumenFinancieroAction::class);
        $resumenDia27 = $resumenAction->execute('2026-12-27', '2026-12-27');
        $resumenDia28 = $resumenAction->execute('2026-12-28', '2026-12-28');

        $this->assertSame(1, $resumenDia27['pnl']['ordenes_cobradas']);
        $this->assertSame('180.00', $resumenDia27['pnl']['ventas_totales_mxn']);
        $this->assertSame(0, $resumenDia28['pnl']['ordenes_cobradas']);

        /** @var GenerarReporteCsvAction $csvAction */
        $csvAction = app(GenerarReporteCsvAction::class);
        $csvDia27 = $csvAction->generarContenido('ventas', '2026-12-27', '2026-12-27');
        $csvDia28 = $csvAction->generarContenido('ventas', '2026-12-28', '2026-12-28');

        $this->assertStringContainsString($orden->folio, $csvDia27);
        $this->assertStringNotContainsString($orden->folio, $csvDia28);
    }

    public function test_cajero_puede_consultar_catalogos_gasto_en_caja(): void
    {
        $res = $this->actingAs($this->cajero, 'sanctum')
            ->getJson('/api/v1/caja/catalogos-gasto');

        $res->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'gasto_categorias' => [['id', 'nombre']],
                    'gasto_tipos' => [['id', 'nombre']],
                    'periodicidades' => [['id', 'nombre', 'dias_equivalentes']],
                ],
            ]);
    }

    public function test_cajero_registra_retiro_como_gasto_en_finanzas_sin_duplicar_movimiento(): void
    {
        $categoria = GastoCategoria::query()->where('nombre', 'Materia prima e insumos')->firstOrFail();
        $tipo = GastoTipo::query()->where('nombre', 'Variable')->firstOrFail();
        $periodicidad = Periodicidad::query()->where('nombre', 'Único')->firstOrFail();
        $efectivo = MetodoPago::query()->where('codigo', 'EFECTIVO')->firstOrFail();

        $res = $this->actingAs($this->cajero, 'sanctum')
            ->postJson("/api/v1/caja/turnos/{$this->turno->id}/movimientos", [
                'tipo' => 'retiro',
                'concepto' => 'Compra hielo',
                'monto_mxn' => '35.00',
                'pin_autorizacion' => '4321',
                'registrar_como_gasto' => true,
                'gasto_categoria_id' => $categoria->id,
                'gasto_tipo_id' => $tipo->id,
                'periodicidad_id' => $periodicidad->id,
            ]);

        $res->assertCreated()
            ->assertJsonPath('data.tipo', 'retiro')
            ->assertJsonPath('data.concepto', 'Compra hielo');

        $this->assertSame(1, CajaMovimiento::query()->where('turno_caja_id', $this->turno->id)->count());
        $this->assertSame(1, Gasto::query()->count());
        $this->assertSame(1, GastoCajaMovimiento::query()->count());

        /** @var CajaMovimiento $mov */
        $mov = CajaMovimiento::query()->firstOrFail();
        /** @var Gasto $gasto */
        $gasto = Gasto::query()->firstOrFail();
        /** @var GastoCajaMovimiento $bridge */
        $bridge = GastoCajaMovimiento::query()->firstOrFail();

        $this->assertSame($efectivo->id, $gasto->metodo_pago_id);
        $this->assertSame('35.00', bcadd((string) $gasto->monto_mxn, '0', 2));
        $this->assertSame($gasto->id, $bridge->gasto_id);
        $this->assertSame($mov->id, $bridge->caja_movimiento_id);

        // No permite cambiar metodo_pago_id en gasto vinculado a caja (422)
        $otroMetodo = MetodoPago::query()->where('codigo', '!=', 'EFECTIVO')->firstOrFail();
        $this->actingAs($this->gerente, 'sanctum')
            ->putJson("/api/v1/finanzas/gastos/{$gasto->id}", [
                'metodo_pago_id' => $otroMetodo->id,
            ])
            ->assertStatus(422);
    }

    public function test_retiro_sin_registrar_como_gasto_no_crea_gasto_en_finanzas(): void
    {
        $res = $this->actingAs($this->cajero, 'sanctum')
            ->postJson("/api/v1/caja/turnos/{$this->turno->id}/movimientos", [
                'tipo' => 'retiro',
                'concepto' => 'Cambio caja',
                'monto_mxn' => '50.00',
                'pin_autorizacion' => '4321',
            ]);

        $res->assertCreated();
        $this->assertSame(1, CajaMovimiento::query()->where('turno_caja_id', $this->turno->id)->count());
        $this->assertSame(0, Gasto::query()->count());
        $this->assertSame(0, GastoCajaMovimiento::query()->count());
    }

    public function test_migracion_backfill_retiros_2026_12_27_es_idempotente_y_segura_en_bd_vacia(): void
    {
        $migrationPath = glob(database_path('migrations/*backfill_retiros_caja_2026_12_27*.php'));
        $this->assertNotEmpty($migrationPath, 'Debe existir la migración de backfill.');

        $migration = require $migrationPath[0];

        // 1. Sobre BD sin retiros del 2026-12-27 termina limpia sin errores
        $migration->up();
        $this->assertSame(0, Gasto::query()->count());

        // 2. Insertar los 4 retiros simulados del 2026-12-27 ($201.00 total)
        $retiros = [
            ['concepto' => 'Hielo', 'monto_mxn' => '35.00', 'creado_en' => '2026-12-27 10:00:00-06:00'],
            ['concepto' => 'Agua ciel', 'monto_mxn' => '14.00', 'creado_en' => '2026-12-27 11:00:00-06:00'],
            ['concepto' => 'Masa', 'monto_mxn' => '52.00', 'creado_en' => '2026-12-27 12:00:00-06:00'],
            ['concepto' => 'Maruchan', 'monto_mxn' => '100.00', 'creado_en' => '2026-12-27 13:00:00-06:00'],
        ];

        foreach ($retiros as $r) {
            DB::table('pos.caja_movimientos')->insert([
                'turno_caja_id' => $this->turno->id,
                'usuario_id' => $this->cajero->id,
                'tipo' => TipoCajaMovimiento::Retiro->value,
                'concepto' => $r['concepto'],
                'monto_mxn' => $r['monto_mxn'],
                'creado_en' => $r['creado_en'],
            ]);
        }

        // Primera corrida: crea exactamente 4 gastos y 4 enlaces
        $migration->up();
        $this->assertSame(4, Gasto::query()->count());
        $this->assertSame(4, GastoCajaMovimiento::query()->count());
        $this->assertSame('201.00', bcadd((string) Gasto::query()->sum('monto_mxn'), '0', 2));

        // Segunda corrida: idempotente, no duplica
        $migration->up();
        $this->assertSame(4, Gasto::query()->count());
        $this->assertSame(4, GastoCajaMovimiento::query()->count());
    }

    public function test_whatsapp_entrega_domicilio_despacha_notificacion_solo_para_domicilio(): void
    {
        Queue::fake();

        $canal = CanalVenta::query()->where('codigo', 'WHATSAPP')->first() ?? CanalVenta::query()->firstOrFail();
        $estadoCobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();

        $ordenDomicilio = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'BM-ENT-DOM',
            'turno_caja_id' => $this->turno->id,
            'canal_venta_id' => $canal->id,
            'estado_id' => $estadoCobrada->id,
            'estado_operativo' => Orden::OPERATIVO_EN_REPARTO,
            'usuario_id' => $this->cajero->id,
            'subtotal_mxn' => '200.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '200.00',
            'cobrado_en' => now(),
        ]);

        OrdenContactoWhatsapp::query()->create([
            'orden_id' => $ordenDomicilio->id,
            'wa_id' => '5217351234567',
            'nombre_perfil' => 'Juan Domicilio',
            'tipo_entrega' => 'DOMICILIO',
            'referencia_pago_esperada' => 'EFECTIVO',
        ]);

        $ordenRecoger = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'BM-ENT-REC',
            'turno_caja_id' => $this->turno->id,
            'canal_venta_id' => $canal->id,
            'estado_id' => $estadoCobrada->id,
            'estado_operativo' => Orden::OPERATIVO_LISTA,
            'usuario_id' => $this->cajero->id,
            'subtotal_mxn' => '150.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '150.00',
            'cobrado_en' => now(),
        ]);

        OrdenContactoWhatsapp::query()->create([
            'orden_id' => $ordenRecoger->id,
            'wa_id' => '5217357654321',
            'nombre_perfil' => 'Ana Recoger',
            'tipo_entrega' => 'RECOGER',
            'referencia_pago_esperada' => 'EFECTIVO',
        ]);

        /** @var ActualizarEstadoOperativoOrdenAction $action */
        $action = app(ActualizarEstadoOperativoOrdenAction::class);

        $action->execute($this->cajero, $ordenDomicilio, Orden::OPERATIVO_ENTREGADA);
        $action->execute($this->cajero, $ordenRecoger, Orden::OPERATIVO_ENTREGADA);

        Queue::assertPushed(NotificarWhatsAppOrdenJob::class, 1);
        Queue::assertPushed(NotificarWhatsAppOrdenJob::class, static function (NotificarWhatsAppOrdenJob $job): bool {
            return $job->waId === '5217351234567'
                && str_contains($job->mensaje, '✅ ¡Tu pedido *BM-ENT-DOM* fue entregado con éxito! Gracias por tu compra en *')
                && str_contains($job->mensaje, '*. ¡Que lo disfrutes!');
        });
    }
}
