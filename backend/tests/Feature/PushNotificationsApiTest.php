<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Actions\CrearOrdenAction;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushOrdenNuevaJob;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Services\WebPushSender;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\PushSubscription;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\PosBaseSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PushNotificationsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(PosBaseSeeder::class);
        Cache::flush();
    }

    public function test_puede_obtener_vapid_key_y_gestionar_suscripciones_push(): void
    {
        config()->set('webpush.public_key', 'BTestPublicKeyVapid123');

        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();

        Sanctum::actingAs($cajero);

        $this->getJson('/api/v1/seguridad/push/vapid-key')
            ->assertOk()
            ->assertJsonPath('data.public_key', 'BTestPublicKeyVapid123');

        $endpoint = 'https://fcm.googleapis.com/fcm/send/test-endpoint-001';

        $this->withHeader('X-Terminal-ID', (string) $terminal->id)
            ->postJson('/api/v1/seguridad/push/suscripciones', [
                'endpoint' => $endpoint,
                'keys' => [
                    'p256dh' => 'BTestP256dhKey',
                    'auth' => 'TestAuthSecret',
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.endpoint', $endpoint)
            ->assertJsonPath('data.terminal_id', $terminal->id);

        $this->assertDatabaseCount('seguridad.push_subscriptions', 1);

        // Idempotente por endpoint
        $this->postJson('/api/v1/seguridad/push/suscripciones', [
            'endpoint' => $endpoint,
            'keys' => [
                'p256dh' => 'BTestP256dhKeyUpdated',
                'auth' => 'TestAuthSecretUpdated',
            ],
        ])->assertCreated();

        $this->assertDatabaseCount('seguridad.push_subscriptions', 1);

        $this->deleteJson('/api/v1/seguridad/push/suscripciones', [
            'endpoint' => $endpoint,
        ])
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertDatabaseCount('seguridad.push_subscriptions', 0);
    }

    public function test_alertas_de_ordenes_whatsapp_responden_con_etag_y_304(): void
    {
        $horario = Horario::query()->create([
            'nombre' => 'Turno Matutino',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '16:00:00',
            'activo' => true,
        ]);
        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $cajero->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        Sanctum::actingAs($cajero);

        // 1. Consulta inicial -> 200 con 0 pendientes y ETag
        $first = $this->withHeader('X-Terminal-ID', (string) $terminal->id)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertOk()
            ->assertJsonPath('data.pendientes_whatsapp', 0);

        $etag = (string) $first->headers->get('ETag');
        $this->assertStringStartsWith('W/"wa-t', $etag);

        // 2. Consulta condicional con mismo ETag -> 304 Not Modified
        $this->withHeaders([
            'X-Terminal-ID' => (string) $terminal->id,
            'If-None-Match' => $etag,
        ])->getJson('/api/v1/pos/ordenes/alertas')
            ->assertStatus(304);

        // 3. Crear orden de WhatsApp y subir versión -> 200 con 1 pendiente
        $canalWa = CanalVenta::query()->where('codigo', 'WHATSAPP')->firstOrFail();
        $prod = Producto::query()->create([
            'sku' => 'BIR-PLATO-1',
            'nombre' => 'Plato de Birria',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '120.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);

        /** @var CrearOrdenAction $crearOrden */
        $crearOrden = app(CrearOrdenAction::class);
        $res = $crearOrden->execute($cajero, $terminal->id, [
            'client_uuid' => (string) Str::uuid(),
            'canal_venta_id' => $canalWa->id,
            'referencia_cliente' => 'WA María (5678)',
            'items' => [['producto_id' => $prod->id, 'cantidad' => 1]],
        ]);
        PosAlertVersion::bump($turno->id);

        $second = $this->withHeaders([
            'X-Terminal-ID' => (string) $terminal->id,
            'If-None-Match' => $etag,
        ])->getJson('/api/v1/pos/ordenes/alertas')
            ->assertOk()
            ->assertJsonPath('data.pendientes_whatsapp', 1)
            ->assertJsonPath('data.ultimas.0.folio', $res['orden']->folio);

        $this->assertNotSame($etag, (string) $second->headers->get('ETag'));
    }

    public function test_job_enviar_push_invoca_sender_con_payload_de_la_orden(): void
    {
        $horario = Horario::query()->create([
            'nombre' => 'Turno Vespertino',
            'hora_inicio' => '17:00:00',
            'hora_fin' => '23:00:00',
            'activo' => true,
        ]);
        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $cajero->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        PushSubscription::query()->create([
            'usuario_id' => $cajero->id,
            'terminal_id' => $terminal->id,
            'endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/test-1',
            'p256dh' => 'BTestKey',
            'auth' => 'AuthKey',
        ]);

        $canalWa = CanalVenta::query()->where('codigo', 'WHATSAPP')->firstOrFail();
        $prod = Producto::query()->create([
            'sku' => 'BIR-TACO-1',
            'nombre' => 'Taco de Birria',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);

        /** @var CrearOrdenAction $crearOrden */
        $crearOrden = app(CrearOrdenAction::class);
        $res = $crearOrden->execute($cajero, $terminal->id, [
            'client_uuid' => (string) Str::uuid(),
            'canal_venta_id' => $canalWa->id,
            'referencia_cliente' => 'WA Carlos (9999)',
            'items' => [['producto_id' => $prod->id, 'cantidad' => 2]],
        ]);

        $captured = [];
        $fakeSender = new class($captured) extends WebPushSender
        {
            /** @var array<int, array<string, mixed>> */
            public array $sentPayloads = [];

            /** @param array<int, array<string, mixed>> $ignored */
            public function __construct(array $ignored) {}

            public function sendToSubscriptions(Collection $subscriptions, array $payload): array
            {
                $this->sentPayloads[] = $payload;

                return ['sent' => $subscriptions->count(), 'expired' => 0, 'failed' => 0];
            }
        };

        $job = new EnviarPushOrdenNuevaJob($res['orden']->id);
        $job->handle($fakeSender);

        $this->assertCount(1, $fakeSender->sentPayloads);
        $this->assertSame($res['orden']->folio, $fakeSender->sentPayloads[0]['folio']);
        $this->assertStringContainsString('70.00', (string) $fakeSender->sentPayloads[0]['body']);
    }
}
