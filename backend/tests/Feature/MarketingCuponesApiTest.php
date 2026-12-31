<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Finanzas\Actions\GenerarResumenFinancieroAction;
use App\Modules\Marketing\Models\CampanaPromocional;
use App\Modules\Marketing\Models\Cupon;
use App\Modules\Marketing\Services\CuponService;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\MotivoCancelacion;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MarketingCuponesApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $cajero;

    private Terminal $terminal;

    private TurnoCaja $turno;

    private CanalVenta $canal;

    private MetodoPago $efectivo;

    private Producto $regalo;

    private Producto $platillo;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->admin = Usuario::factory()->create([
            'pin_hash' => Hash::make('4321'),
        ]);
        $this->admin->assignRole('administrador');

        $this->cajero = Usuario::factory()->create();
        $this->cajero->assignRole('cajero');

        $this->terminal = Terminal::query()->firstOrFail();
        $horario = Horario::query()->firstOrFail();

        $this->turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => now(),
        ]);

        $this->canal = CanalVenta::query()->where('requiere_mesa', false)->firstOrFail();
        $this->efectivo = MetodoPago::query()->where('codigo', 'EFECTIVO')->firstOrFail();

        $this->regalo = Producto::query()->where('id', 19)->first()
            ?? Producto::query()->where('activo', true)->where('tipo', 'simple')->orderBy('id')->firstOrFail();
        $this->platillo = Producto::query()->where('activo', true)->where('tipo', 'simple')->where('id', '!=', $this->regalo->id)->where('precio_base_mxn', '>=', 50)->first()
            ?? Producto::query()->where('activo', true)->where('tipo', 'simple')->where('id', '!=', $this->regalo->id)->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_puede_listar_crear_editar_campanas_y_emitir_cupon_manual(): void
    {
        Sanctum::actingAs($this->cajero);
        $this->getJson('/api/v1/admin/marketing/campanas')->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/admin/marketing/campanas')->assertOk();

        $creada = $this->postJson('/api/v1/admin/marketing/campanas', [
            'nombre' => 'Promo Prueba Facebook',
            'tipo' => CampanaPromocional::TIPO_DINAMICA_FACEBOOK,
            'producto_regalo_id' => $this->regalo->id,
            'consumo_minimo_entre_semana_mxn' => 80,
            'consumo_minimo_fin_semana_mxn' => 120,
            'vigencia_dias_cupon' => 7,
        ])->assertCreated()->json('data');

        $campanaId = (int) $creada['id'];

        $this->patchJson("/api/v1/admin/marketing/campanas/{$campanaId}", [
            'activo' => false,
            'consumo_minimo_entre_semana_mxn' => 90,
        ])->assertOk()
            ->assertJsonPath('data.activo', false)
            ->assertJsonPath('data.consumo_minimo_entre_semana_mxn', '90.00');

        $cuponRes = $this->postJson('/api/v1/admin/marketing/cupones', [
            'campana_id' => $campanaId,
            'dias_vigencia' => 5,
        ])->assertCreated();

        $codigo = (string) $cuponRes->json('data.codigo');
        $this->assertNotEmpty($codigo);

        $this->getJson('/api/v1/admin/marketing/cupones')
            ->assertOk()
            ->assertJsonFragment(['codigo' => $codigo, 'estado' => Cupon::ESTADO_EMITIDO]);
    }

    public function test_validar_cupon_en_pos_respeta_consumo_minimo_y_fin_de_semana(): void
    {
        $campana = CampanaPromocional::query()->create([
            'codigo' => 'test-finde-'.Str::lower(Str::random(4)),
            'nombre' => 'Test Fin de Semana',
            'tipo' => CampanaPromocional::TIPO_BIENVENIDA_CLUB,
            'producto_regalo_id' => $this->regalo->id,
            'consumo_minimo_entre_semana_mxn' => '100.00',
            'consumo_minimo_fin_semana_mxn' => '135.00',
            'vigencia_dias_cupon' => 10,
            'activo' => true,
        ]);

        $cupon = app(CuponService::class)->emitirCuponManual($campana);
        Sanctum::actingAs($this->cajero);

        // Miércoles (entre semana)
        Carbon::setTestNow(Carbon::create(2026, 12, 30, 12, 0, 0, 'America/Mexico_City'));
        $this->getJson("/api/v1/pos/cupones/{$cupon->codigo}?subtotal_mxn=99.00")
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'CONSUMO_MINIMO_NO_ALCANZADO');

        $this->getJson("/api/v1/pos/cupones/{$cupon->codigo}?subtotal_mxn=100.00")
            ->assertOk()
            ->assertJsonPath('data.producto_regalo_id', $this->regalo->id)
            ->assertJsonPath('data.consumo_minimo_mxn', '100.00');

        // Sábado (fin de semana)
        Carbon::setTestNow(Carbon::create(2027, 1, 2, 12, 0, 0, 'America/Mexico_City'));
        $this->getJson("/api/v1/pos/cupones/{$cupon->codigo}?subtotal_mxn=120.00")
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'CONSUMO_MINIMO_NO_ALCANZADO');

        $this->getJson("/api/v1/pos/cupones/{$cupon->codigo}?subtotal_mxn=135.00")
            ->assertOk()
            ->assertJsonPath('data.consumo_minimo_mxn', '135.00');
    }

    public function test_ciclo_de_vida_cupon_en_orden_calcula_descuento_servidor_libera_y_canjea_con_premio_referido(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 30, 13, 0, 0, 'America/Mexico_City'));
        $service = app(CuponService::class);

        $campanaAmigo = CampanaPromocional::query()->create([
            'codigo' => 'ref-amigo-test',
            'nombre' => 'Referido Amigo Test',
            'tipo' => CampanaPromocional::TIPO_REFERIDO_AMIGO,
            'producto_regalo_id' => $this->regalo->id,
            'consumo_minimo_entre_semana_mxn' => '100.00',
            'consumo_minimo_fin_semana_mxn' => '135.00',
            'vigencia_dias_cupon' => 14,
            'activo' => true,
        ]);

        CampanaPromocional::query()->updateOrCreate(
            ['codigo' => 'ref-premio-test'],
            [
                'nombre' => 'Referido Premio Test',
                'tipo' => CampanaPromocional::TIPO_REFERIDO_PREMIO,
                'producto_regalo_id' => $this->regalo->id,
                'consumo_minimo_entre_semana_mxn' => '100.00',
                'consumo_minimo_fin_semana_mxn' => '135.00',
                'vigencia_dias_cupon' => 14,
                'tope_mensual_por_cliente' => 5,
                'activo' => true,
            ],
        );

        $referente = $service->obtenerOCrearCodigoReferido('5217350000001', 'Referente');
        $cupon = $service->emitirCuponManual($campanaAmigo, 14, null, $referente->id);

        $precioPlatillo = (float) $this->platillo->precio_base_mxn;
        $cantidad = max(1, (int) ceil(120 / max(1, $precioPlatillo)));
        $subtotalSinRegalo = round($precioPlatillo * $cantidad, 2);
        $precioRegalo = number_format((float) $this->regalo->precio_base_mxn, 2, '.', '');

        Sanctum::actingAs($this->cajero);

        // 1. Crear orden con cupón e intento de manipular descuento_mxn=999.00
        $resOrden = $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => (string) Str::uuid(),
                'canal_venta_id' => $this->canal->id,
                'descuento_mxn' => '999.00',
                'cupon_codigo' => $cupon->codigo,
                'items' => [
                    ['producto_id' => $this->platillo->id, 'cantidad' => $cantidad],
                ],
            ])->assertCreated();

        $ordenId = (int) $resOrden->json('data.id');
        $this->assertSame($precioRegalo, (string) $resOrden->json('data.descuento_mxn'));
        $this->assertSame(number_format($subtotalSinRegalo, 2, '.', ''), (string) $resOrden->json('data.total_mxn'));
        $this->assertSame(Cupon::ESTADO_RESERVADO, $cupon->fresh()->estado);

        // 2. No permite usar el mismo cupón en otra orden mientras esté reservado
        $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => (string) Str::uuid(),
                'canal_venta_id' => $this->canal->id,
                'cupon_codigo' => $cupon->codigo,
                'items' => [
                    ['producto_id' => $this->platillo->id, 'cantidad' => $cantidad],
                ],
            ])->assertStatus(409)
            ->assertJsonPath('error_code', 'CUPON_RESERVADO');

        // 3. Cancelar orden libera el cupón (reservado -> emitido)
        $motivo = MotivoCancelacion::query()->firstOrFail();
        $this->postJson("/api/v1/pos/ordenes/{$ordenId}/cancelacion", [
            'motivo_id' => $motivo->id,
            'pin_autorizacion' => '4321',
            'reingresa_stock' => false,
            'detalle' => 'Prueba liberación cupón',
        ])->assertOk();

        $cuponLiberado = $cupon->fresh();
        $this->assertSame(Cupon::ESTADO_EMITIDO, $cuponLiberado->estado);
        $this->assertNull($cuponLiberado->orden_id);
        $this->assertNull($cuponLiberado->descuento_aplicado_mxn);

        // 4. Volver a usar cupón y cobrar -> canjeado + premio referente + P&L
        $resOrden2 = $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => (string) Str::uuid(),
                'canal_venta_id' => $this->canal->id,
                'cupon_codigo' => $cupon->codigo,
                'items' => [
                    ['producto_id' => $this->platillo->id, 'cantidad' => $cantidad],
                ],
                'pagos' => [
                    [
                        'metodo_pago_id' => $this->efectivo->id,
                        'monto_mxn' => number_format($subtotalSinRegalo, 2, '.', ''),
                        'monto_recibido_mxn' => number_format($subtotalSinRegalo, 2, '.', ''),
                    ],
                ],
            ])->assertCreated();

        $orden2Id = (int) $resOrden2->json('data.id');
        $this->assertSame(Cupon::ESTADO_CANJEADO, $cupon->fresh()->estado);
        $this->assertSame(1, (int) $campanaAmigo->fresh()->canjes_realizados);

        // Confirmar idempotencia: llamar de nuevo no duplica premio
        $service->confirmarCanjePorOrden($orden2Id);

        $premios = Cupon::query()
            ->where('cliente_club_id', $referente->id)
            ->whereHas('campana', static fn ($q) => $q->where('tipo', CampanaPromocional::TIPO_REFERIDO_PREMIO))
            ->count();
        $this->assertSame(1, $premios);

        // 5. P&L expone ventas_brutas_mxn y descuentos_mxn
        $hoy = Carbon::now('America/Mexico_City')->toDateString();
        $resumen = app(GenerarResumenFinancieroAction::class)->execute($hoy, $hoy);
        $this->assertSame(number_format($subtotalSinRegalo + (float) $precioRegalo, 2, '.', ''), $resumen['pnl']['ventas_brutas_mxn']);
        $this->assertSame($precioRegalo, $resumen['pnl']['descuentos_mxn']);
        $this->assertSame(number_format($subtotalSinRegalo, 2, '.', ''), $resumen['pnl']['ventas_totales_mxn']);
    }

    public function test_club_birriero_es_unico_por_wa_id_de_por_vida(): void
    {
        CampanaPromocional::query()->updateOrCreate(
            ['codigo' => 'club-test-unico'],
            [
                'nombre' => 'Club Test Único',
                'tipo' => CampanaPromocional::TIPO_BIENVENIDA_CLUB,
                'producto_regalo_id' => $this->regalo->id,
                'consumo_minimo_entre_semana_mxn' => '100.00',
                'consumo_minimo_fin_semana_mxn' => '135.00',
                'vigencia_dias_cupon' => 10,
                'activo' => true,
            ],
        );

        $service = app(CuponService::class);
        $primero = $service->emitirCuponClub('5217359999999', 'Ana');
        $segundo = $service->emitirCuponClub('5217359999999', 'Ana');

        $this->assertFalse($primero['ya_existia']);
        $this->assertTrue($segundo['ya_existia']);
        $this->assertSame($primero['cupon']?->codigo, $segundo['cupon']?->codigo);
    }

    public function test_rechaza_cupon_expirado_y_campana_inactiva(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 30, 12, 0, 0, 'America/Mexico_City'));
        $service = app(CuponService::class);

        $campana = CampanaPromocional::query()->create([
            'codigo' => 'test-exp-'.Str::lower(Str::random(4)),
            'nombre' => 'Campaña Expirada Test',
            'tipo' => CampanaPromocional::TIPO_DINAMICA_FACEBOOK,
            'producto_regalo_id' => $this->regalo->id,
            'consumo_minimo_entre_semana_mxn' => '0.00',
            'consumo_minimo_fin_semana_mxn' => '0.00',
            'vigencia_dias_cupon' => 5,
            'activo' => true,
        ]);

        $cupon = $service->emitirCuponManual($campana, 2);
        $cupon->update(['expira_en' => Carbon::now('America/Mexico_City')->subMinute()]);

        Sanctum::actingAs($this->cajero);
        $this->getJson("/api/v1/pos/cupones/{$cupon->codigo}?subtotal_mxn=100.00")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'CUPON_EXPIRADO');

        $cupon->update(['expira_en' => Carbon::now('America/Mexico_City')->addDays(5)]);
        $campana->update(['activo' => false]);

        $this->getJson("/api/v1/pos/cupones/{$cupon->codigo}?subtotal_mxn=100.00")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'CAMPANA_INACTIVA');
    }

    public function test_expirar_orden_pendiente_pago_libera_cupon_reservado(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 30, 12, 0, 0, 'America/Mexico_City'));
        $service = app(CuponService::class);

        $campana = CampanaPromocional::query()->create([
            'codigo' => 'test-ttl-'.Str::lower(Str::random(4)),
            'nombre' => 'Campaña TTL Test',
            'tipo' => CampanaPromocional::TIPO_BIENVENIDA_CLUB,
            'producto_regalo_id' => $this->regalo->id,
            'consumo_minimo_entre_semana_mxn' => '0.00',
            'consumo_minimo_fin_semana_mxn' => '0.00',
            'vigencia_dias_cupon' => 10,
            'activo' => true,
        ]);

        $cupon = $service->emitirCuponManual($campana);

        $orden = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'WA-TTL-TEST-1',
            'turno_caja_id' => $this->turno->id,
            'canal_venta_id' => $this->canal->id,
            'usuario_id' => $this->cajero->id,
            'estado_id' => EstadoOrden::query()->where('codigo', 'PENDIENTE_PAGO')->firstOrFail()->id,
            'estado_operativo' => Orden::OPERATIVO_PENDIENTE_VALIDACION,
            'subtotal_mxn' => '100.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '25.00',
            'total_mxn' => '75.00',
            'expira_en' => now()->subMinutes(5),
        ]);

        $service->reservarEnOrden($cupon, $orden->id, 25.00);
        $this->assertSame(Cupon::ESTADO_RESERVADO, $cupon->fresh()->estado);

        $this->artisan('pos:expirar-ordenes-whatsapp')->assertSuccessful();

        $cuponLiberado = $cupon->fresh();
        $this->assertSame(Cupon::ESTADO_EMITIDO, $cuponLiberado->estado);
        $this->assertNull($cuponLiberado->orden_id);
        $this->assertNull($cuponLiberado->descuento_aplicado_mxn);
    }

    public function test_cancelar_regalo_no_descuenta_alimentos(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 30, 12, 0, 0, 'America/Mexico_City'));
        [$orden, $cupon, $comida, $regalo] = $this->crearOrdenConCupon(minEntreSemana: 1, minFinSemana: 1);

        $res = $this->cancelarItem($orden, $regalo)->assertOk();

        $precio = (float) $this->platillo->precio_base_mxn;
        $res->assertJsonPath('data.descuento_mxn', '0.00')
            ->assertJsonPath('data.total_mxn', number_format($precio * 2, 2, '.', ''));
        $this->assertCuponLiberado($cupon);
        foreach ($comida as $item) {
            $this->assertSame(EstadoOrdenItem::Activo, $item->fresh()?->estado);
        }
    }

    public function test_bajar_del_minimo_libera_cupon_y_cancela_regalo(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 30, 12, 0, 0, 'America/Mexico_City'));
        [$orden, $cupon, $comida, $regalo] = $this->crearOrdenConCupon(minEntreSemana: 2, minFinSemana: 2);

        $res = $this->cancelarItem($orden, $comida[0])->assertOk();

        $precio = number_format((float) $this->platillo->precio_base_mxn, 2, '.', '');
        $res->assertJsonPath('data.descuento_mxn', '0.00')
            ->assertJsonPath('data.subtotal_mxn', $precio)
            ->assertJsonPath('data.total_mxn', $precio);
        $this->assertCuponLiberado($cupon);
        $this->assertSame(EstadoOrdenItem::Cancelado, $regalo->fresh()?->estado);
        $this->assertDatabaseHas('pos.orden_item_cancelaciones', ['orden_item_id' => $regalo->id]);
        $this->assertDatabaseHas('pos.outbox_events', ['event_type' => 'pos.orden_item.cancelado', 'aggregate_id' => $regalo->id]);
        $estados = collect($res->json('data.items'))->pluck('estado', 'id');
        $this->assertSame(EstadoOrdenItem::Cancelado->value, $estados[$regalo->id]);
    }

    public function test_cancelar_todos_los_items_cancela_la_orden(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 30, 12, 0, 0, 'America/Mexico_City'));
        [$orden, $cupon, $comida, $regalo] = $this->crearOrdenConCupon(minEntreSemana: 0, minFinSemana: 0);

        $this->cancelarItem($orden, $comida[0])->assertOk();
        $this->assertSame(Cupon::ESTADO_RESERVADO, $cupon->fresh()?->estado);

        $this->cancelarItem($orden, $comida[1])->assertOk()
            ->assertJsonPath('data.descuento_mxn', '0.00')
            ->assertJsonPath('data.total_mxn', '0.00');

        $this->assertCuponLiberado($cupon);
        $this->assertSame(EstadoOrdenItem::Cancelado, $regalo->fresh()?->estado);
        $this->assertSame('CANCELADA', $orden->fresh()?->estado?->codigo);
        $this->assertSame(Orden::OPERATIVO_CANCELADA, $orden->fresh()?->estado_operativo);
        $this->assertDatabaseHas('pos.orden_cancelaciones', ['orden_id' => $orden->id, 'reingresa_stock' => false]);
        $this->assertDatabaseHas('pos.outbox_events', ['event_type' => 'pos.orden.cancelada', 'aggregate_id' => $orden->id]);
    }

    public function test_el_minimo_al_cancelar_usa_el_dia_de_la_cdmx_y_no_el_utc(): void
    {
        // Viernes 19:00 CST = sábado 01:00 UTC: aplica el mínimo entre semana.
        Carbon::setTestNow(Carbon::create(2027, 1, 1, 19, 0, 0, 'America/Mexico_City'));
        [$orden, $cupon, $comida, $regalo] = $this->crearOrdenConCupon(minEntreSemana: 1, minFinSemana: 2);

        $this->cancelarItem($orden, $comida[0])->assertOk()
            ->assertJsonPath('data.descuento_mxn', number_format((float) $this->regalo->precio_base_mxn, 2, '.', ''));

        $this->assertSame(Cupon::ESTADO_RESERVADO, $cupon->fresh()?->estado);
        $this->assertSame(EstadoOrdenItem::Activo, $regalo->fresh()?->estado);
    }

    /**
     * Orden con dos líneas de un platillo más el regalo; los mínimos son múltiplos del precio del platillo.
     *
     * @return array{0: Orden, 1: Cupon, 2: array<int, OrdenItem>, 3: OrdenItem}
     */
    private function crearOrdenConCupon(int $minEntreSemana, int $minFinSemana): array
    {
        $precio = (float) $this->platillo->precio_base_mxn;
        $campana = CampanaPromocional::query()->create([
            'codigo' => 'test-cancel-'.Str::lower(Str::random(4)),
            'nombre' => 'Cancelación Test',
            'tipo' => CampanaPromocional::TIPO_DINAMICA_FACEBOOK,
            'producto_regalo_id' => $this->regalo->id,
            'consumo_minimo_entre_semana_mxn' => number_format($precio * $minEntreSemana, 2, '.', ''),
            'consumo_minimo_fin_semana_mxn' => number_format($precio * $minFinSemana, 2, '.', ''),
            'vigencia_dias_cupon' => 10,
            'activo' => true,
        ]);
        $cupon = app(CuponService::class)->emitirCuponManual($campana);

        Sanctum::actingAs($this->cajero);
        $ordenId = (int) $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => (string) Str::uuid(),
                'canal_venta_id' => $this->canal->id,
                'cupon_codigo' => $cupon->codigo,
                'items' => [
                    ['producto_id' => $this->platillo->id, 'cantidad' => 1],
                    ['producto_id' => $this->platillo->id, 'cantidad' => 1],
                ],
            ])->assertCreated()->json('data.id');

        $items = OrdenItem::query()->where('orden_id', $ordenId)->orderBy('id')->get();

        return [Orden::query()->findOrFail($ordenId), $cupon, [$items[0], $items[1]], $items[2]];
    }

    private function cancelarItem(Orden $orden, OrdenItem $item): TestResponse
    {
        return $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson("/api/v1/pos/ordenes/{$orden->id}/items/{$item->id}/cancelacion", [
                'motivo_id' => MotivoCancelacion::query()->firstOrFail()->id,
                'pin_autorizacion' => '4321',
                'reingresa_stock' => false,
            ]);
    }

    private function assertCuponLiberado(Cupon $cupon): void
    {
        $liberado = $cupon->fresh();
        $this->assertSame(Cupon::ESTADO_EMITIDO, $liberado?->estado);
        $this->assertNull($liberado->orden_id);
        $this->assertNull($liberado->descuento_aplicado_mxn);
    }
}
