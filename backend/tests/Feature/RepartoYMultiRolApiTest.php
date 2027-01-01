<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushOrdenNuevaJob;
use App\Modules\Pos\Jobs\EnviarPushRepartoListoJob;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenContactoWhatsapp;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OrdenReparto;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Services\AsignarRepartidorService;
use App\Modules\Pos\Services\WebPushSender;
use App\Modules\Seguridad\Models\PushSubscription;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RepartoYMultiRolApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $cajero;

    private Usuario $repartidorA;

    private Usuario $repartidorB;

    private Terminal $terminal;

    private TurnoCaja $turno;

    private CanalVenta $canalWhatsapp;

    private EstadoOrden $estadoCobrada;

    private EstadoOrden $estadoPendientePago;

    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $horario = Horario::query()->firstOrFail();

        $this->admin = Usuario::factory()->create(['activo' => true]);
        $this->admin->assignRole('administrador');

        $this->cajero = Usuario::factory()->create(['activo' => true]);
        $this->cajero->assignRole('cajero');

        $this->repartidorA = Usuario::factory()->create(['activo' => true, 'nombre' => 'Repartidor Uno']);
        $this->repartidorA->assignRole('repartidor');

        $this->repartidorB = Usuario::factory()->create(['activo' => true, 'nombre' => 'Repartidor Dos']);
        $this->repartidorB->assignRole('repartidor');

        $this->turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        $this->canalWhatsapp = CanalVenta::query()->where('codigo', 'WHATSAPP')->firstOrFail();
        $this->estadoCobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();
        $this->estadoPendientePago = EstadoOrden::query()->where('codigo', 'PENDIENTE_PAGO')->firstOrFail();
        $this->producto = Producto::query()->where('activo', true)->firstOrFail();
    }

    public function test_admin_puede_crear_y_actualizar_usuario_con_multiples_roles_y_rol_repartidor(): void
    {
        $created = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/seguridad/usuarios', [
                'nombre' => 'Cajero Repartidor',
                'email' => 'mixto@birriaelmuneco.com',
                'password' => 'Secreta123!',
                'roles' => ['cajero', 'repartidor'],
            ]);

        $created->assertCreated()
            ->assertJsonPath('data.email', 'mixto@birriaelmuneco.com');

        /** @var list<string> $rolesCreados */
        $rolesCreados = $created->json('data.roles');
        sort($rolesCreados);
        $this->assertSame(['cajero', 'repartidor'], $rolesCreados);

        $userId = (int) $created->json('data.id');

        $updated = $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/seguridad/usuarios/{$userId}", [
                'roles' => ['gerente', 'repartidor'],
            ]);

        $updated->assertOk();
        /** @var list<string> $rolesActualizados */
        $rolesActualizados = $updated->json('data.roles');
        sort($rolesActualizados);
        $this->assertSame(['gerente', 'repartidor'], $rolesActualizados);

        // Fallback con campo singular 'rol'
        $fallback = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/seguridad/usuarios', [
                'nombre' => 'Solo Repartidor',
                'email' => 'solo.rep@birriaelmuneco.com',
                'password' => 'Secreta123!',
                'rol' => 'repartidor',
            ]);

        $fallback->assertCreated()
            ->assertJsonPath('data.roles', ['repartidor']);

        // Rechaza arreglo vacío o rol inválido
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/seguridad/usuarios', [
                'nombre' => 'Invalido',
                'email' => 'inv@birriaelmuneco.com',
                'password' => 'Secreta123!',
                'roles' => [],
            ])
            ->assertStatus(422);
    }

    public function test_repartidor_puro_recibe_403_en_caja_finanzas_admin_y_ordenes_de_caja(): void
    {
        $this->actingAs($this->repartidorA, 'sanctum')
            ->getJson('/api/v1/caja/turnos')
            ->assertStatus(403);

        $this->actingAs($this->repartidorA, 'sanctum')
            ->getJson('/api/v1/finanzas/catalogos')
            ->assertStatus(403);

        $this->actingAs($this->repartidorA, 'sanctum')
            ->getJson('/api/v1/seguridad/usuarios')
            ->assertStatus(403);

        $this->actingAs($this->repartidorA, 'sanctum')
            ->getJson('/api/v1/pos/ordenes')
            ->assertStatus(403);

        $this->actingAs($this->repartidorA, 'sanctum')
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertStatus(403);
    }

    public function test_reparto_ordenes_filtra_domicilio_cobradas_y_oculta_montos_a_repartidor_puro(): void
    {
        $domicilioLista = $this->crearOrdenWhatsapp('ORD-DOM-01', 'DOMICILIO', $this->estadoCobrada, Orden::OPERATIVO_LISTA);
        $this->crearOrdenWhatsapp('ORD-REC-01', 'RECOGER', $this->estadoCobrada, Orden::OPERATIVO_LISTA);
        $this->crearOrdenWhatsapp('ORD-PEN-01', 'DOMICILIO', $this->estadoPendientePago, Orden::OPERATIVO_PENDIENTE_VALIDACION);

        $respRep = $this->actingAs($this->repartidorA, 'sanctum')
            ->getJson('/api/v1/pos/reparto/ordenes')
            ->assertOk();

        $dataRep = $respRep->json('data');
        $this->assertCount(1, $dataRep);
        $this->assertSame($domicilioLista->id, $dataRep[0]['id']);
        $this->assertSame('ORD-DOM-01', $dataRep[0]['folio']);
        $this->assertTrue($dataRep[0]['pagado']);
        $this->assertSame('Calle Hidalgo 10, Centro', $dataRep[0]['direccion_entrega']);
        $this->assertArrayNotHasKey('total_mxn', $dataRep[0]);

        // Cajero sí ve total_mxn
        $respCajero = $this->actingAs($this->cajero, 'sanctum')
            ->getJson('/api/v1/pos/reparto/ordenes')
            ->assertOk();

        $this->assertSame('180.00', $respCajero->json('data.0.total_mxn'));

        // Si el turno ya cerró hoy, sigue mostrando los pedidos DOMICILIO del día actual
        $this->turno->update([
            'estado' => EstadoTurnoCaja::Cerrado,
            'cerrado_en' => now(),
        ]);

        $this->actingAs($this->repartidorA, 'sanctum')
            ->getJson('/api/v1/pos/reparto/ordenes')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_flujo_repartidor_asignacion_atomica_y_bloqueo_de_transiciones_invalidas(): void
    {
        Queue::fake();

        $orden = $this->crearOrdenWhatsapp('ORD-DOM-02', 'DOMICILIO', $this->estadoCobrada, Orden::OPERATIVO_EN_COCINA);
        $ordenRecoger = $this->crearOrdenWhatsapp('ORD-REC-02', 'RECOGER', $this->estadoCobrada, Orden::OPERATIVO_LISTA);

        // Repartidor NO puede pasar en_cocina -> lista
        $this->actingAs($this->repartidorA, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => 'lista',
            ])
            ->assertStatus(403);

        // Cajero pasa en_cocina -> lista y despacha Web Push a repartidores
        $this->actingAs($this->cajero, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => 'lista',
            ])
            ->assertOk()
            ->assertJsonPath('data.estado_operativo', 'lista');

        Queue::assertPushed(EnviarPushRepartoListoJob::class, fn (EnviarPushRepartoListoJob $job): bool => $job->ordenId === $orden->id);

        // Repartidor NO puede tomar pedido RECOGER ni saltar directo a entregada
        $this->actingAs($this->repartidorA, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$ordenRecoger->id}/estado-operativo", [
                'estado_operativo' => 'en_reparto',
            ])
            ->assertStatus(422);

        $this->actingAs($this->repartidorA, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => 'entregada',
            ])
            ->assertStatus(403);

        // Repartidor A toma pedido: lista -> en_reparto
        $this->actingAs($this->repartidorA, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => 'en_reparto',
            ])
            ->assertOk()
            ->assertJsonPath('data.estado_operativo', 'en_reparto')
            ->assertJsonPath('data.reparto.repartidor_id', $this->repartidorA->id);

        $this->assertDatabaseHas('pos.orden_repartos', [
            'orden_id' => $orden->id,
            'repartidor_usuario_id' => $this->repartidorA->id,
        ]);

        // Si un segundo repartidor intenta tomar una orden ya asignada en pos.orden_repartos -> 409 REPARTO_YA_ASIGNADO
        $ordenConReparto = $this->crearOrdenWhatsapp('ORD-DOM-03', 'DOMICILIO', $this->estadoCobrada, Orden::OPERATIVO_LISTA);
        OrdenReparto::query()->create([
            'orden_id' => $ordenConReparto->id,
            'repartidor_usuario_id' => $this->repartidorA->id,
            'tomado_en' => now(),
        ]);

        $this->actingAs($this->repartidorB, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$ordenConReparto->id}/estado-operativo", [
                'estado_operativo' => 'en_reparto',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'REPARTO_YA_ASIGNADO');

        // Repartidor NO puede retroceder en_reparto -> lista
        $this->actingAs($this->repartidorA, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => 'lista',
            ])
            ->assertStatus(403);

        // Repartidor A marca entregada: en_reparto -> entregada
        $this->actingAs($this->repartidorA, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => 'entregada',
            ])
            ->assertOk()
            ->assertJsonPath('data.estado_operativo', 'entregada');

        $reparto = OrdenReparto::query()->findOrFail($orden->id);
        $this->assertNotNull($reparto->entregado_en);
    }

    public function test_web_push_segmentado_entre_caja_y_repartidores(): void
    {
        $orden = $this->crearOrdenWhatsapp('ORD-PUSH-01', 'DOMICILIO', $this->estadoCobrada, Orden::OPERATIVO_LISTA);

        PushSubscription::query()->create([
            'usuario_id' => $this->cajero->id,
            'terminal_id' => $this->terminal->id,
            'endpoint' => 'https://push.test/cajero',
            'p256dh' => 'key-cajero',
            'auth' => 'auth-cajero',
        ]);

        PushSubscription::query()->create([
            'usuario_id' => $this->repartidorA->id,
            'terminal_id' => $this->terminal->id,
            'endpoint' => 'https://push.test/repartidor',
            'p256dh' => 'key-rep',
            'auth' => 'auth-rep',
        ]);

        /** @var list<string> $endpointsOrdenNueva */
        $endpointsOrdenNueva = [];
        /** @var list<string> $endpointsRepartoListo */
        $endpointsRepartoListo = [];

        $mock = $this->createMock(WebPushSender::class);
        $mock->method('sendToSubscriptions')
            ->willReturnCallback(function (Collection $subs, array $payload) use (&$endpointsOrdenNueva, &$endpointsRepartoListo): array {
                $endpoints = $subs->pluck('endpoint')->values()->all();
                if (($payload['title'] ?? '') === 'Pedido listo para entrega') {
                    $endpointsRepartoListo = $endpoints;
                } else {
                    $endpointsOrdenNueva = $endpoints;
                }

                return ['sent' => count($endpoints), 'expired' => 0, 'failed' => 0];
            });

        $this->app->instance(WebPushSender::class, $mock);

        (new EnviarPushOrdenNuevaJob($orden->id, 'nueva_orden'))->handle($mock);
        $this->assertSame(['https://push.test/cajero'], $endpointsOrdenNueva);

        (new EnviarPushRepartoListoJob($orden->id))->handle($mock);
        sort($endpointsRepartoListo);
        $this->assertSame(['https://push.test/cajero', 'https://push.test/repartidor'], $endpointsRepartoListo);
    }

    /** @return array<string, array{string}> */
    public static function horasDelDiaLocal(): array
    {
        return [
            'inicio del día' => ['00:00:00'],
            'madrugada' => ['01:41:00'],
            'antes de las seis' => ['05:59:59'],
            'después de las 18:00' => ['18:30:00'],
            'fin del día' => ['23:59:59'],
        ];
    }

    #[DataProvider('horasDelDiaLocal')]
    public function test_sin_turno_abierto_reparto_muestra_solo_el_dia_local(string $hora): void
    {
        $this->travelTo(Carbon::parse('2027-01-09 23:59:59', 'America/Mexico_City'));
        $this->crearOrdenWhatsapp('ORD-AYER', 'DOMICILIO', $this->estadoCobrada, Orden::OPERATIVO_LISTA);

        $this->travelTo(Carbon::parse('2027-01-10 '.$hora, 'America/Mexico_City'));
        $hoy = $this->crearOrdenWhatsapp('ORD-HOY', 'DOMICILIO', $this->estadoCobrada, Orden::OPERATIVO_LISTA);
        $this->turno->update(['estado' => EstadoTurnoCaja::Cerrado, 'cerrado_en' => now()]);

        $this->actingAs($this->repartidorA, 'sanctum')
            ->getJson('/api/v1/pos/reparto/ordenes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $hoy->id);
    }

    #[DataProvider('horasDelDiaLocal')]
    public function test_sin_turno_las_entregas_del_repartidor_cuentan_por_dia_local(string $hora): void
    {
        foreach (['2027-01-09 23:59:59' => 'ORD-AYER', '2027-01-10 '.$hora => 'ORD-HOY'] as $momento => $folio) {
            $this->travelTo(Carbon::parse($momento, 'America/Mexico_City'));
            $orden = $this->crearOrdenWhatsapp($folio, 'DOMICILIO', $this->estadoCobrada, Orden::OPERATIVO_ENTREGADA);
            OrdenReparto::query()->create([
                'orden_id' => $orden->id,
                'repartidor_usuario_id' => $this->repartidorA->id,
                'tomado_en' => now(),
                'entregado_en' => now(),
            ]);
        }

        $filas = collect(app(AsignarRepartidorService::class)->listarConMetricas(null))->keyBy('id');

        $this->assertSame(1, $filas[$this->repartidorA->id]['entregas_turno']);
    }

    private function crearOrdenWhatsapp(
        string $folio,
        string $tipoEntrega,
        EstadoOrden $estado,
        string $estadoOperativo,
    ): Orden {
        $orden = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => $folio,
            'turno_caja_id' => $this->turno->id,
            'usuario_id' => $this->cajero->id,
            'canal_venta_id' => $this->canalWhatsapp->id,
            'referencia_cliente' => 'Juan Pérez',
            'estado_id' => $estado->id,
            'estado_operativo' => $estadoOperativo,
            'subtotal_mxn' => '180.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '180.00',
            'notas' => 'Tocar timbre negro',
            'cobrado_en' => $estado->codigo === 'COBRADA' ? now() : null,
        ]);

        OrdenContactoWhatsapp::query()->create([
            'orden_id' => $orden->id,
            'wa_id' => '5217351234567',
            'nombre_perfil' => 'Juan Pérez',
            'tipo_entrega' => $tipoEntrega,
            'referencia_pago_esperada' => $folio,
            'direccion_entrega' => $tipoEntrega === 'DOMICILIO' ? 'Calle Hidalgo 10, Centro' : null,
            'referencias_domicilio' => $tipoEntrega === 'DOMICILIO' ? 'Portón blanco' : null,
            'maps_url' => $tipoEntrega === 'DOMICILIO' ? 'https://maps.google.com/?q=18.81,-98.95' : null,
            'distancia_km' => $tipoEntrega === 'DOMICILIO' ? '2.40' : null,
        ]);

        OrdenItem::query()->create([
            'orden_id' => $orden->id,
            'producto_id' => $this->producto->id,
            'nombre_snapshot' => 'Orden de 3 Quesabirrias',
            'cantidad' => 1,
            'precio_unitario_mxn' => '180.00',
            'tasa_iva_snapshot' => '0.00',
            'notas' => 'Con todo',
        ]);

        return $orden;
    }
}
