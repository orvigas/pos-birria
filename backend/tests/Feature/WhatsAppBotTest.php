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
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushOrdenNuevaJob;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppBotTest extends TestCase
{
    use RefreshDatabase;

    private string $appSecret = 'test_meta_app_secret_123';

    private string $verifyToken = 'test_verify_token_abc';

    private string $phoneNumberId = '109876543210';

    private string $png1x1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        // Configurar cuenta bancaria en BD para pruebas de prepago
        ConfiguracionParametro::query()->where('llave', 'pagos.banco')->update(['valor' => 'BBVA']);
        ConfiguracionParametro::query()->where('llave', 'pagos.titular')->update(['valor' => 'Birriería El Muñeco']);
        ConfiguracionParametro::query()->where('llave', 'pagos.clabe')->update(['valor' => '012345678901234567']);
        app(ConfiguracionService::class)->invalidateCache(true);

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.phone_number_id', $this->phoneNumberId);
        config()->set('whatsapp.access_token', 'EAAG_test_token');
        config()->set('whatsapp.app_secret', $this->appSecret);
        config()->set('whatsapp.verify_token', $this->verifyToken);
        config()->set('whatsapp.terminal_codigo', 'CAJA-01');
        config()->set('delivery.ors_api_key', '');
        config()->set('queue.default', 'sync');

        Storage::fake('local');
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

    public function test_flujo_rapido_prepago_comprobante_validacion_manual_y_eta_dinamico(): void
    {
        $pngBytes = base64_decode($this->png1x1, true);
        Http::fake([
            'https://graph.facebook.com/*/media_receipt_1' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1'], 200),
            'https://lookaside.fbsbx.com/*' => Http::response($pngBytes !== false ? $pngBytes : '', 200, ['Content-Type' => 'image/png']),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
        ]);
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);

        [$horario, $cajero] = $this->openShiftWithMenu();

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

        // 1. Pedido directo en texto
        $this->sendWebhookText($waId, 'wamid.fast.1', 'Pedido: 3x Taco de Birria, 2x Refresco', 'Ana López');
        // 2. A domicilio -> location_request_message
        $this->sendWebhookInteractive($waId, 'wamid.fast.2', 'button_reply', 'btn_domicilio', 'A domicilio', 'Ana López');
        // 3. Pin GPS en Cuautla (~2.5 km -> tarifa $35.00) -> solicita referencias de domicilio (TKT-041)
        $this->sendWebhookLocation($waId, 'wamid.fast.3', 18.8120, -98.9480, 'Casa Ana', 'Centro Cuautla', 'Ana López');
        // 3b. Cliente envía referencias de domicilio
        $this->sendWebhookText($waId, 'wamid.fast.3b', 'Casa azul portón blanco entre Morelos y Juárez', 'Ana López');
        // 4. Confirmar -> bot crea orden PENDIENTE_PAGO inmediata y envía Folio + CLABE + TTL (sin push todavía)
        $this->sendWebhookInteractive($waId, 'wamid.fast.4', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Ana López');
        $this->assertDatabaseCount('pos.ordenes', 1);
        Queue::assertNotPushed(EnviarPushOrdenNuevaJob::class);

        // 5. Cliente envía imagen de comprobante CON caption "Hola, aquí va mi pago" (NO duplica orden ni reinicia sesión)
        $this->sendWebhookImage($waId, 'wamid.fast.5', 'media_receipt_1', 'Hola, aquí va mi pago', 'Ana López');

        $this->assertDatabaseCount('pos.ordenes', 1);

        /** @var Orden $orden */
        $orden = Orden::query()->with(['estado', 'canalVenta', 'items', 'contactoWhatsapp', 'comprobantesPago'])->firstOrFail();
        $this->assertSame('PENDIENTE_PAGO', $orden->estado->codigo);
        $this->assertSame('WHATSAPP', $orden->canalVenta->codigo);
        $this->assertSame('200.00', (string) $orden->total_mxn); // 3*35 + 2*30 + 35 envío
        $this->assertCount(1, $orden->comprobantesPago);
        $this->assertNotNull($orden->contactoWhatsapp);

        Queue::assertPushedOn('push', EnviarPushOrdenNuevaJob::class, static fn (EnviarPushOrdenNuevaJob $job): bool => $job->ordenId === $orden->id && $job->tipo === 'comprobante');

        // 6. Cajero visualiza comprobante autenticado y aprueba pago
        Sanctum::actingAs($cajero);
        $this->get("/api/v1/pos/ordenes/{$orden->id}/comprobante")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/validar-pago", [
            'clave_rastreo' => 'SPEI-998877',
            'tiempo_estimado_min' => 25,
        ])
            ->assertOk()
            ->assertJsonPath('data.estado.codigo', 'COBRADA')
            ->assertJsonPath('data.contacto_whatsapp.tiempo_estimado_min', 25);

        // Verifica que se despachó WhatsApp de confirmación con rango 25 a 30 minutos
        Queue::assertPushedOn('whatsapp', NotificarWhatsAppOrdenJob::class, static fn (NotificarWhatsAppOrdenJob $job): bool => $job->waId === '527351112233'
            && str_contains($job->mensaje, '25 a 30 minutos')
            && str_contains($job->mensaje, 'Pago confirmado'));
    }

    public function test_toggle_envios_desactivados_bloquea_domicilio_y_ofrece_solo_recoger(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);

        ConfiguracionParametro::query()->where('llave', 'bot.envios_activos')->update(['valor' => 'false']);
        app(ConfiguracionService::class)->invalidateCache(true);

        [$horario] = $this->openShiftWithMenu();
        $cat = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Birria', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horario->id);

        $taco = Producto::query()->create([
            'sku' => 'BIR-TACO-NO-DELIV',
            'nombre' => 'Taco de Birria',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $taco->categorias()->attach($cat->id);
        $menu->productos()->attach($taco->id, ['orden_display' => 1, 'activo' => true]);

        $waId = '5217354445566';
        $this->sendWebhookText($waId, 'wamid.nodeliv.1', '2 tacos birria', 'Mario');
        $this->sendWebhookInteractive($waId, 'wamid.nodeliv.2', 'button_reply', 'btn_domicilio', 'A domicilio', 'Mario');

        // Ningún mensaje debió ser location_request_message y debió avisar sin repartidores
        Http::assertSent(static function (ClientRequest $req): bool {
            $data = $req->data();

            return ($data['interactive']['type'] ?? '') === 'button'
                && str_contains((string) ($data['interactive']['body']['text'] ?? ''), 'repartidores');
        });
    }

    public function test_rechazar_comprobante_permite_reenvio_sobre_misma_orden(): void
    {
        $pngBytes = base64_decode($this->png1x1, true);
        Http::fake([
            'https://graph.facebook.com/*/media_r*' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=2'], 200),
            'https://lookaside.fbsbx.com/*' => Http::response($pngBytes !== false ? $pngBytes : '', 200, ['Content-Type' => 'image/png']),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
        ]);
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);

        [$horario, $cajero] = $this->openShiftWithMenu();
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
        $this->sendWebhookText($waId, 'wamid.r.1', '1 combo muneco', 'Juan');
        $this->sendWebhookInteractive($waId, 'wamid.r.2', 'list_reply', "opt_{$grupo->id}_{$agua->id}", 'Agua de Horchata', 'Juan');
        $this->sendWebhookInteractive($waId, 'wamid.r.3', 'button_reply', 'btn_recoger', 'Recoger en local', 'Juan');
        $this->sendWebhookInteractive($waId, 'wamid.r.4', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Juan');
        $this->sendWebhookImage($waId, 'wamid.r.5', 'media_r1', '', 'Juan');

        $orden = Orden::query()->firstOrFail();

        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/rechazar-pago", [
            'motivo_rechazo' => 'Imagen borrosa',
            'cancelar_orden' => false,
        ])->assertOk()->assertJsonPath('data.estado.codigo', 'PENDIENTE_PAGO');

        // Reenvío de comprobante -> NO duplica orden, agrega 2do comprobante a la misma orden
        $this->sendWebhookImage($waId, 'wamid.r.6', 'media_r2', '', 'Juan');
        $this->assertDatabaseCount('pos.ordenes', 1);
        $this->assertSame(2, $orden->comprobantesPago()->count());
    }

    public function test_el_bot_cobra_el_extra_calculado_igual_que_el_pos(): void
    {
        $pngBytes = base64_decode($this->png1x1, true);
        Http::fake([
            'https://graph.facebook.com/*/media_r*' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=2'], 200),
            'https://lookaside.fbsbx.com/*' => Http::response($pngBytes !== false ? $pngBytes : '', 200, ['Content-Type' => 'image/png']),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
        ]);
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);

        [$horario, $cajero] = $this->openShiftWithMenu();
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
            'precio_incluido_mxn' => '30.00',
        ]);
        $agua->update(['precio_base_mxn' => '36.00']);
        $grupo->opciones()->attach($agua->id, ['precio_extra_mxn' => '0.00', 'activo' => true]);

        $waId = '5215512345678';
        $this->sendWebhookText($waId, 'wamid.r.1', '1 combo muneco', 'Juan');
        $this->sendWebhookInteractive($waId, 'wamid.r.2', 'list_reply', "opt_{$grupo->id}_{$agua->id}", 'Agua de Horchata', 'Juan');
        $this->sendWebhookInteractive($waId, 'wamid.r.3', 'button_reply', 'btn_recoger', 'Recoger en local', 'Juan');
        // El resumen previo a confirmar debe coincidir con lo que después se cobra
        $enviado = Http::recorded()->map(static fn (array $par): string => (string) json_encode($par[0]->data()))->implode(' ');
        $this->assertStringContainsString('186.00', $enviado);
        $this->sendWebhookInteractive($waId, 'wamid.r.4', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Juan');
        $this->sendWebhookImage($waId, 'wamid.r.5', 'media_r1', '', 'Juan');

        $this->assertSame('186.00', (string) Orden::query()->firstOrFail()->total_mxn);
    }

    /**
     * @return array{0: Horario, 1: Usuario}
     */
    private function openShiftWithMenu(): array
    {
        $this->travelTo(CarbonImmutable::create(2026, 5, 10, 11, 0, 0, 'America/Mexico_City'));

        $horario = Horario::query()->create([
            'nombre' => 'Turno Día',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '16:00:00',
            'activo' => true,
        ]);
        foreach (range(1, 7) as $diaSemana) {
            HorarioDia::query()->create([
                'horario_id' => $horario->id,
                'dia_semana' => $diaSemana,
            ]);
        }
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

        return [$horario, $cajero];
    }

    private function sendWebhookText(string $from, string $wamid, string $body, string $contactName = 'Cliente'): void
    {
        $this->postSigned([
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
        ]);
    }

    private function sendWebhookImage(string $from, string $wamid, string $mediaId, string $caption = '', string $contactName = 'Cliente'): void
    {
        $this->postSigned([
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
                            'type' => 'image',
                            'image' => [
                                'id' => $mediaId,
                                'mime_type' => 'image/png',
                                'caption' => $caption,
                            ],
                        ]],
                    ],
                ]],
            ]],
        ]);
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
        $this->postSigned([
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
        ]);
    }

    private function sendWebhookInteractive(
        string $from,
        string $wamid,
        string $interactiveType,
        string $replyId,
        string $replyTitle,
        string $contactName = 'Cliente',
    ): void {
        $this->postSigned([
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
        ]);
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
