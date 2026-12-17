<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushOrdenNuevaJob;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\CatalogoBaseSeeder;
use Database\Seeders\PosBaseSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppBotTest extends TestCase
{
    use RefreshDatabase;

    private string $appSecret = 'test_meta_app_secret_123';

    private string $verifyToken = 'test_verify_token_abc';

    private string $phoneNumberId = '109876543210';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(CatalogoBaseSeeder::class);
        $this->seed(PosBaseSeeder::class);

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.phone_number_id', $this->phoneNumberId);
        config()->set('whatsapp.access_token', 'EAAG_test_token');
        config()->set('whatsapp.app_secret', $this->appSecret);
        config()->set('whatsapp.verify_token', $this->verifyToken);
        config()->set('whatsapp.terminal_codigo', 'CAJA-01');
        config()->set('delivery.ors_api_key', '');
        config()->set('queue.default', 'sync');

        Cache::flush();
    }

    public function test_webhook_verify_acepta_token_valido_y_rechaza_invalido(): void
    {
        $this->get("/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token={$this->verifyToken}&hub.challenge=challenge_9988")
            ->assertOk()
            ->assertSee('challenge_9988');

        $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=challenge_9988')
            ->assertForbidden();
    }

    public function test_webhook_post_valida_firma_hmac_sha256(): void
    {
        $body = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);

        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)
            ->assertUnauthorized();

        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalida',
        ], $body)->assertForbidden();

        $sig = 'sha256='.hash_hmac('sha256', $body, $this->appSecret);
        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $body)->assertOk();
    }

    public function test_bot_responde_horarios_y_no_crea_orden_si_no_hay_turno_abierto(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out.1']]], 200)]);

        $horario = Horario::query()->create([
            'nombre' => 'Birria Matutina',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '15:00:00',
            'activo' => true,
        ]);
        HorarioDia::query()->create(['horario_id' => $horario->id, 'dia_semana' => 6]);
        HorarioDia::query()->create(['horario_id' => $horario->id, 'dia_semana' => 7]);

        $this->sendWebhookInteractive('5215512345678', 'wamid.closed.1', 'button_reply', 'btn_ver_menu', 'Ver Menú');

        $this->assertDatabaseCount('pos.ordenes', 0);

        Http::assertSent(static function (ClientRequest $req): bool {
            $data = $req->data();

            return ($data['to'] ?? '') === '525512345678'
                && ($data['type'] ?? '') === 'text'
                && str_contains((string) ($data['text']['body'] ?? ''), 'Birria Matutina');
        });
    }

    public function test_flujo_rapido_de_3_pasos_con_parser_ubicacion_gps_y_tarifa_envio_cuautla(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([EnviarPushOrdenNuevaJob::class]);

        $horario = $this->openShiftWithMenu();

        $cat = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Birria', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horario->id);

        $taco = Producto::query()->create([
            'sku' => 'BIR-TACO',
            'nombre' => 'Taco de Birria',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $taco->categorias()->attach($cat->id);
        $menu->productos()->attach($taco->id, ['orden_display' => 1, 'activo' => true]);

        $refresco = Producto::query()->create([
            'sku' => 'BEB-REFRESCO',
            'nombre' => 'Refresco',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '30.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $refresco->categorias()->attach($cat->id);
        $menu->productos()->attach($refresco->id, ['orden_display' => 2, 'activo' => true]);

        $waId = '5217351112233';

        // Paso 1: Pedido directo en texto (como desde mini-carrito o escritura rápida) -> responde con botones A domicilio / Recoger
        $this->sendWebhookText($waId, 'wamid.fast.1', 'Pedido: 3x Taco de Birria, 2x Refresco', 'Ana López');
        // Duplicado ignorado
        $this->sendWebhookText($waId, 'wamid.fast.1', 'Pedido: 3x Taco de Birria, 2x Refresco', 'Ana López');

        // Paso 2: Toca "A domicilio" -> bot envía location_request_message nativo
        $this->sendWebhookInteractive($waId, 'wamid.fast.2', 'button_reply', 'btn_domicilio', 'A domicilio', 'Ana López');

        // Paso 3: Envía pin GPS en Cuautla (~2.5 km desde origen -> tramo 2-4 km = $35.00 MXN con Haversine x1.30)
        $this->sendWebhookLocation($waId, 'wamid.fast.3', 18.8120, -98.9480, 'Casa Ana', 'Centro Cuautla', 'Ana López');

        // Paso 4: Confirmar pedido -> crea orden ABIERTA con 3 items (3 tacos + 2 refrescos + SYS-DELIVERY $35)
        $this->sendWebhookInteractive($waId, 'wamid.fast.4', 'button_reply', 'btn_confirmar_orden', 'Confirmar pedido', 'Ana López');

        $this->assertDatabaseCount('pos.ordenes', 1);

        /** @var Orden $orden */
        $orden = Orden::query()->with(['estado', 'canalVenta', 'items'])->firstOrFail();
        $this->assertSame('ABIERTA', $orden->estado->codigo);
        $this->assertSame('WHATSAPP', $orden->canalVenta->codigo);
        // 3*35 (105) + 2*30 (60) + envío $35 = 200.00
        $this->assertSame('200.00', (string) $orden->total_mxn);
        $this->assertCount(3, $orden->items);
        $this->assertStringContainsString('https://maps.google.com/?q=18.812000,-98.948000', (string) $orden->notas);

        Queue::assertPushedOn('push', EnviarPushOrdenNuevaJob::class, static fn (EnviarPushOrdenNuevaJob $job): bool => $job->ordenId === $orden->id);

        // Verifica que se envió location_request_message y NUNCA plantilla de pago
        $sentTypes = [];
        foreach (Http::recorded() as [$req, $res]) {
            $data = $req->data();
            $this->assertNotSame('template', $data['type'] ?? null);
            $this->assertSame('527351112233', $data['to'] ?? null);
            $sentTypes[] = $data['interactive']['type'] ?? $data['type'] ?? '';
        }
        $this->assertContains('location_request_message', $sentTypes);
    }

    public function test_envio_fuera_de_rango_mayor_a_8km_no_crea_orden_y_ofrece_recoger(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);

        $horario = $this->openShiftWithMenu();
        $cat = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Birria', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horario->id);

        $taco = Producto::query()->create([
            'sku' => 'BIR-TACO-2',
            'nombre' => 'Taco de Birria',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $taco->categorias()->attach($cat->id);
        $menu->productos()->attach($taco->id, ['orden_display' => 1, 'activo' => true]);

        $waId = '5217359998877';

        $this->sendWebhookText($waId, 'wamid.far.1', '2 tacos birria', 'Carlos');
        $this->sendWebhookInteractive($waId, 'wamid.far.2', 'button_reply', 'btn_domicilio', 'A domicilio', 'Carlos');
        // Coordenada a ~20 km (Cuernavaca/Yautepec) -> fuera de rango (> 8 km)
        $this->sendWebhookLocation($waId, 'wamid.far.3', 18.9200, -99.1000, 'Lejos', 'Yautepec', 'Carlos');

        $this->assertDatabaseCount('pos.ordenes', 0);

        Http::assertSent(static function (ClientRequest $req): bool {
            $data = $req->data();

            return ($data['interactive']['type'] ?? '') === 'button'
                && str_contains((string) ($data['interactive']['body']['text'] ?? ''), 'rango máximo de envío');
        });
    }

    public function test_flujo_interactivo_con_combo_y_recoger_en_local_crea_orden_sin_envio(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([EnviarPushOrdenNuevaJob::class]);

        $horario = $this->openShiftWithMenu();
        $cat = Categoria::query()->where('nombre', 'Promociones')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Birria', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horario->id);

        $agua = Producto::query()->create([
            'sku' => 'BEB-HORCHATA',
            'nombre' => 'Agua de Horchata',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);

        $combo = Producto::query()->create([
            'sku' => 'CMB-BIRRIA-1',
            'nombre' => 'Combo Muñeco',
            'descripcion' => 'Plato birria + bebida',
            'tipo' => TipoProducto::Combo,
            'precio_base_mxn' => '180.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $combo->categorias()->attach($cat->id);
        $menu->productos()->attach($combo->id, ['orden_display' => 1, 'activo' => true]);

        $grupo = ComboGrupo::query()->create([
            'combo_producto_id' => $combo->id,
            'nombre' => 'Bebida a elegir',
            'cantidad_requerida' => 1,
            'orden_display' => 1,
        ]);
        $grupo->opciones()->attach($agua->id, ['precio_extra_mxn' => '0.00', 'activo' => true]);

        $waId = '5215512345678';

        $this->sendWebhookText($waId, 'wamid.cmb.1', 'hola', 'Juan Pérez');
        $this->sendWebhookInteractive($waId, 'wamid.cmb.2', 'button_reply', 'btn_ver_menu', 'Elegir por lista', 'Juan Pérez');
        $this->sendWebhookInteractive($waId, 'wamid.cmb.3', 'list_reply', "cat_{$cat->id}", 'Promociones', 'Juan Pérez');
        $this->sendWebhookInteractive($waId, 'wamid.cmb.4', 'list_reply', "prod_{$menu->id}_{$combo->id}", 'Combo Muñeco', 'Juan Pérez');
        $this->sendWebhookInteractive($waId, 'wamid.cmb.5', 'list_reply', "opt_{$grupo->id}_{$agua->id}", 'Agua de Horchata', 'Juan Pérez');
        $this->sendWebhookInteractive($waId, 'wamid.cmb.6', 'button_reply', 'btn_recoger', 'Recoger en local', 'Juan Pérez');
        $this->sendWebhookInteractive($waId, 'wamid.cmb.7', 'button_reply', 'btn_confirmar_orden', 'Confirmar pedido', 'Juan Pérez');

        $this->assertDatabaseCount('pos.ordenes', 1);

        /** @var Orden $orden */
        $orden = Orden::query()->with(['estado', 'canalVenta', 'items.componentes'])->firstOrFail();
        $this->assertSame('ABIERTA', $orden->estado->codigo);
        $this->assertSame('180.00', (string) $orden->total_mxn);
        $this->assertCount(1, $orden->items);
        $this->assertCount(1, $orden->items[0]->componentes);
    }

    private function openShiftWithMenu(): Horario
    {
        $horario = Horario::query()->create([
            'nombre' => 'Turno Día',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '16:00:00',
            'activo' => true,
        ]);
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $cajero->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        return $horario;
    }

    private function sendWebhookText(string $from, string $wamid, string $body, string $contactName = 'Cliente'): void
    {
        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA_1',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $this->phoneNumberId],
                        'contacts' => [['wa_id' => $from, 'profile' => ['name' => $contactName]]],
                        'messages' => [[
                            'from' => $from,
                            'id' => $wamid,
                            'timestamp' => (string) time(),
                            'type' => 'text',
                            'text' => ['body' => $body],
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->postSigned($payload);
    }

    private function sendWebhookLocation(
        string $from,
        string $wamid,
        float $lat,
        float $lng,
        string $name,
        string $address,
        string $contactName = 'Cliente',
    ): void {
        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA_1',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $this->phoneNumberId],
                        'contacts' => [['wa_id' => $from, 'profile' => ['name' => $contactName]]],
                        'messages' => [[
                            'from' => $from,
                            'id' => $wamid,
                            'timestamp' => (string) time(),
                            'type' => 'location',
                            'location' => [
                                'latitude' => $lat,
                                'longitude' => $lng,
                                'name' => $name,
                                'address' => $address,
                            ],
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->postSigned($payload);
    }

    private function sendWebhookInteractive(
        string $from,
        string $wamid,
        string $interactiveType,
        string $replyId,
        string $replyTitle,
        string $contactName = 'Cliente',
    ): void {
        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA_1',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $this->phoneNumberId],
                        'contacts' => [['wa_id' => $from, 'profile' => ['name' => $contactName]]],
                        'messages' => [[
                            'from' => $from,
                            'id' => $wamid,
                            'timestamp' => (string) time(),
                            'type' => 'interactive',
                            'interactive' => [
                                'type' => $interactiveType,
                                $interactiveType => [
                                    'id' => $replyId,
                                    'title' => $replyTitle,
                                ],
                            ],
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->postSigned($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSigned(array $payload): void
    {
        $raw = (string) json_encode($payload);
        $sig = 'sha256='.hash_hmac('sha256', $raw, $this->appSecret);

        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $raw)->assertOk();
    }
}
