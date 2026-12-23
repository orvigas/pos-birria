<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Horario;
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
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogoBaseSeeder;
use Database\Seeders\ConfiguracionBaseSeeder;
use Database\Seeders\PosBaseSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppTkt041Test extends TestCase
{
    use RefreshDatabase;

    private string $appSecret = 'test_meta_app_secret_041';

    private string $phoneNumberId = '109876543210';

    private string $png1x1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::create(2026, 5, 10, 11, 0, 0, 'America/Mexico_City'));

        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(CatalogoBaseSeeder::class);
        $this->seed(PosBaseSeeder::class);
        $this->seed(ConfiguracionBaseSeeder::class);

        ConfiguracionParametro::query()->where('llave', 'pagos.banco')->update(['valor' => 'BBVA']);
        ConfiguracionParametro::query()->where('llave', 'pagos.titular')->update(['valor' => 'Birriería El Muñeco']);
        ConfiguracionParametro::query()->where('llave', 'pagos.clabe')->update(['valor' => '012345678901234567']);
        app(ConfiguracionService::class)->invalidateCache(true);

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.phone_number_id', $this->phoneNumberId);
        config()->set('whatsapp.access_token', 'EAAG_test_token');
        config()->set('whatsapp.app_secret', $this->appSecret);
        config()->set('whatsapp.terminal_codigo', 'CAJA-01');
        config()->set('delivery.ors_api_key', '');
        config()->set('queue.default', 'sync');

        Storage::fake('local');
        Cache::flush();
    }

    public function test_creacion_temprana_pendiente_pago_sin_falsa_alarma_y_adjuntado_de_comprobante_sin_duplicar(): void
    {
        $pngBytes = base64_decode($this->png1x1, true);
        Http::fake([
            'https://graph.facebook.com/*/media_ok_1' => Http::response(['url' => 'https://lookaside.fbsbx.com/wa/m1'], 200),
            'https://lookaside.fbsbx.com/*' => Http::response($pngBytes !== false ? $pngBytes : '', 200, ['Content-Type' => 'image/png']),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
        ]);
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);

        [$cajero, $terminal] = $this->openShiftWithCatalog();
        $waId = '5217351110001';

        // 1. Pedido rápido -> carrito ofrece 3 botones <= 20 chars (btn_finalizar, btn_agregar_mas, btn_vaciar_carrito)
        $this->sendWebhookText($waId, 'wamid.041.1', '2 tacos birria', 'Pedro');

        Http::assertSent(static function (ClientRequest $req): bool {
            $buttons = $req->data()['interactive']['action']['buttons'] ?? [];
            $ids = array_map(static fn (array $b): string => (string) ($b['reply']['id'] ?? ''), $buttons);

            return $ids === ['btn_finalizar', 'btn_agregar_mas', 'btn_vaciar_carrito'];
        });

        // 2. Finalizar -> 3 opciones de entrega (btn_delivery, btn_pickup, btn_comer_aqui)
        $this->sendWebhookInteractive($waId, 'wamid.041.2', 'button_reply', 'btn_finalizar', 'Finalizar pedido', 'Pedro');

        Http::assertSent(static function (ClientRequest $req): bool {
            $buttons = $req->data()['interactive']['action']['buttons'] ?? [];
            $ids = array_map(static fn (array $b): string => (string) ($b['reply']['id'] ?? ''), $buttons);

            return $ids === ['btn_delivery', 'btn_pickup', 'btn_comer_aqui'];
        });

        // 3. Elegir Recoger en local -> Resumen
        $this->sendWebhookInteractive($waId, 'wamid.041.3', 'button_reply', 'btn_pickup', 'Recoger en local', 'Pedro');

        // 4. Confirmar -> crea orden PENDIENTE_PAGO inmediata con estado_operativo = pendiente_validacion y expira_en
        $this->sendWebhookInteractive($waId, 'wamid.041.4', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Pedro');

        $this->assertDatabaseCount('pos.ordenes', 1);
        /** @var Orden $orden */
        $orden = Orden::query()->with(['estado', 'contactoWhatsapp'])->firstOrFail();
        $this->assertSame('PENDIENTE_PAGO', $orden->estado->codigo);
        $this->assertSame(Orden::OPERATIVO_PENDIENTE_VALIDACION, $orden->estado_operativo);
        $this->assertNotNull($orden->expira_en);
        $this->assertSame('RECOGER', $orden->contactoWhatsapp?->tipo_entrega);

        // CERO falsas alarmas: no push y /alertas muestra pendientes_pago_whatsapp=0 y esperando_comprobante_whatsapp=1
        Queue::assertNotPushed(EnviarPushOrdenNuevaJob::class);

        Sanctum::actingAs($cajero);
        $this->withHeader('X-Terminal-ID', (string) $terminal->id)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertOk()
            ->assertJsonPath('data.pendientes_whatsapp', 0)
            ->assertJsonPath('data.pendientes_pago_whatsapp', 0)
            ->assertJsonPath('data.esperando_comprobante_whatsapp', 1)
            ->assertJsonCount(0, 'data.ultimas');

        // 5. Llega comprobante -> adjunta a la orden existente SIN duplicar y AHORA SÍ dispara alerta + push
        $this->sendWebhookImage($waId, 'wamid.041.5', 'media_ok_1', '', 'Pedro');

        $this->assertDatabaseCount('pos.ordenes', 1);
        $this->assertSame(1, $orden->comprobantesPago()->count());
        Queue::assertPushedOn('push', EnviarPushOrdenNuevaJob::class, static fn (EnviarPushOrdenNuevaJob $j): bool => $j->ordenId === $orden->id);

        $this->withHeader('X-Terminal-ID', (string) $terminal->id)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertOk()
            ->assertJsonPath('data.pendientes_whatsapp', 1)
            ->assertJsonPath('data.pendientes_pago_whatsapp', 1)
            ->assertJsonPath('data.esperando_comprobante_whatsapp', 0)
            ->assertJsonCount(1, 'data.ultimas');
    }

    public function test_cron_expira_ordenes_impagas_tras_ttl_y_respeta_ordenes_con_comprobante_pendiente(): void
    {
        $pngBytes = base64_decode($this->png1x1, true);
        Http::fake([
            'https://graph.facebook.com/*/media_keep_1' => Http::response(['url' => 'https://lookaside.fbsbx.com/wa/mk1'], 200),
            'https://lookaside.fbsbx.com/*' => Http::response($pngBytes !== false ? $pngBytes : '', 200, ['Content-Type' => 'image/png']),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
        ]);
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);

        $this->openShiftWithCatalog();

        // Cliente A confirma pero nunca manda comprobante
        $waA = '5217351110011';
        $this->sendWebhookText($waA, 'wamid.exp.a1', '1 taco birria', 'Cliente A');
        $this->sendWebhookInteractive($waA, 'wamid.exp.a2', 'button_reply', 'btn_pickup', 'Recoger en local', 'Cliente A');
        $this->sendWebhookInteractive($waA, 'wamid.exp.a3', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Cliente A');

        // Cliente B confirma y SÍ manda comprobante
        $waB = '5217351110012';
        $this->sendWebhookText($waB, 'wamid.exp.b1', '1 taco birria', 'Cliente B');
        $this->sendWebhookInteractive($waB, 'wamid.exp.b2', 'button_reply', 'btn_pickup', 'Recoger en local', 'Cliente B');
        $this->sendWebhookInteractive($waB, 'wamid.exp.b3', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Cliente B');
        $this->sendWebhookImage($waB, 'wamid.exp.b4', 'media_keep_1', '', 'Cliente B');

        $ordenes = Orden::query()->orderBy('id')->get();
        /** @var Orden $ordenA */
        $ordenA = $ordenes[0];
        /** @var Orden $ordenB */
        $ordenB = $ordenes[1];

        // Avanzar 35 minutos (> TTL 30 min) y ejecutar cron
        $this->travel(35)->minutes();
        Artisan::call('pos:expirar-ordenes-whatsapp');

        $ordenA->refresh()->load('estado');
        $ordenB->refresh()->load('estado');

        // Orden A debe cancelarse, limpiar expira_en, limpiar sesión, auditar y notificar
        $this->assertSame('CANCELADA', $ordenA->estado->codigo);
        $this->assertSame(Orden::OPERATIVO_CANCELADA, $ordenA->estado_operativo);
        $this->assertNull($ordenA->expira_en);

        /** @var WhatsAppSessionRepository $sessions */
        $sessions = app(WhatsAppSessionRepository::class);
        $this->assertSame('inicio', $sessions->load($waA)['state']);

        $this->assertTrue(
            AuditLog::query()
                ->where('accion', 'expirar_orden_whatsapp')
                ->where('entidad_id', (string) $ordenA->id)
                ->exists(),
        );
        Queue::assertPushedOn('whatsapp', NotificarWhatsAppOrdenJob::class, static fn (NotificarWhatsAppOrdenJob $j): bool => $j->waId === '527351110011'
            && str_contains($j->mensaje, 'expiró automáticamente'));

        // Orden B tiene comprobante pendiente -> NO debe cancelarse
        $this->assertSame('PENDIENTE_PAGO', $ordenB->estado->codigo);
        $this->assertSame(Orden::OPERATIVO_PENDIENTE_VALIDACION, $ordenB->estado_operativo);
    }

    public function test_rechazar_pago_renueva_ttl_y_cancelar_cliente_cancela_orden_impaga(): void
    {
        $pngBytes = base64_decode($this->png1x1, true);
        Http::fake([
            'https://graph.facebook.com/*/media_rej_1' => Http::response(['url' => 'https://lookaside.fbsbx.com/wa/mr1'], 200),
            'https://lookaside.fbsbx.com/*' => Http::response($pngBytes !== false ? $pngBytes : '', 200, ['Content-Type' => 'image/png']),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
        ]);
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);

        [$cajero] = $this->openShiftWithCatalog();
        $waId = '5217351110022';

        $this->sendWebhookText($waId, 'wamid.rej.1', '2 tacos birria', 'Luis');
        $this->sendWebhookInteractive($waId, 'wamid.rej.2', 'button_reply', 'btn_pickup', 'Recoger en local', 'Luis');
        $this->sendWebhookInteractive($waId, 'wamid.rej.3', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Luis');
        $this->sendWebhookImage($waId, 'wamid.rej.4', 'media_rej_1', '', 'Luis');

        /** @var Orden $orden */
        $orden = Orden::query()->firstOrFail();
        $expiraOriginal = $orden->expira_en;
        $this->assertNotNull($expiraOriginal);

        // Avanzar 20 minutos y rechazar sin cancelar -> debe renovar expira_en (+30 min desde ahora)
        $this->travel(20)->minutes();
        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/rechazar-pago", [
            'motivo_rechazo' => 'Foto borrosa',
            'cancelar_orden' => false,
        ])->assertOk();

        $orden->refresh();
        $this->assertNotNull($orden->expira_en);
        $this->assertTrue($orden->expira_en->gt($expiraOriginal));

        // Ahora el cliente decide escribir "cancelar" en esperando_comprobante -> cancela orden impaga
        $this->sendWebhookText($waId, 'wamid.rej.5', 'cancelar', 'Luis');
        $orden->refresh()->load('estado');
        $this->assertSame('CANCELADA', $orden->estado->codigo);
        $this->assertSame(Orden::OPERATIVO_CANCELADA, $orden->estado_operativo);
        $this->assertNull($orden->expira_en);
    }

    public function test_domicilio_exige_referencias_minimo_5_chars_y_flujo_operativo_notifica_en_lista_y_en_reparto(): void
    {
        $pngBytes = base64_decode($this->png1x1, true);
        Http::fake([
            'https://graph.facebook.com/*/media_dom_1' => Http::response(['url' => 'https://lookaside.fbsbx.com/wa/md1'], 200),
            'https://lookaside.fbsbx.com/*' => Http::response($pngBytes !== false ? $pngBytes : '', 200, ['Content-Type' => 'image/png']),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
        ]);
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);

        [$cajero] = $this->openShiftWithCatalog();
        $waId = '5217351110033';

        $this->sendWebhookText($waId, 'wamid.dom.1', '2 tacos birria', 'Sofía');
        $this->sendWebhookInteractive($waId, 'wamid.dom.2', 'button_reply', 'btn_finalizar', 'Finalizar pedido', 'Sofía');
        $this->sendWebhookInteractive($waId, 'wamid.dom.3', 'button_reply', 'btn_delivery', 'A domicilio', 'Sofía');
        $this->sendWebhookLocation($waId, 'wamid.dom.4', 18.8120, -98.9480, 'Casa Sofía', 'Centro Cuautla', 'Sofía');

        /** @var WhatsAppSessionRepository $sessions */
        $sessions = app(WhatsAppSessionRepository::class);
        $this->assertSame('referencias_domicilio', $sessions->load($waId)['state']);

        // Referencia muy corta (< 5 chars) -> permanece en referencias_domicilio
        $this->sendWebhookText($waId, 'wamid.dom.5', 'azul', 'Sofía');
        $this->assertSame('referencias_domicilio', $sessions->load($waId)['state']);

        // Referencia válida (>= 5 chars) -> pasa a confirmacion
        $this->sendWebhookText($waId, 'wamid.dom.6', 'Casa azul con portón negro frente al parque', 'Sofía');
        $this->assertSame('confirmacion', $sessions->load($waId)['state']);

        $this->sendWebhookInteractive($waId, 'wamid.dom.7', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Sofía');
        $this->sendWebhookImage($waId, 'wamid.dom.8', 'media_dom_1', '', 'Sofía');

        /** @var Orden $orden */
        $orden = Orden::query()->with('contactoWhatsapp')->firstOrFail();
        $this->assertSame('DOMICILIO', $orden->contactoWhatsapp?->tipo_entrega);
        $this->assertSame('Casa azul con portón negro frente al parque', $orden->contactoWhatsapp?->referencias_domicilio);
        $this->assertNotNull($orden->contactoWhatsapp?->direccion_entrega);
        $this->assertNotNull($orden->contactoWhatsapp?->maps_url);
        $this->assertNotNull($orden->contactoWhatsapp?->distancia_km);

        // Validar pago -> COBRADA + en_cocina + expira_en null
        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/validar-pago", ['tiempo_estimado_min' => 20])
            ->assertOk()
            ->assertJsonPath('data.estado.codigo', 'COBRADA')
            ->assertJsonPath('data.estado_operativo', 'en_cocina')
            ->assertJsonPath('data.expira_en', null)
            ->assertJsonPath('data.contacto_whatsapp.referencias_domicilio', 'Casa azul con portón negro frente al parque');

        // Reporte financiero P&L sigue contabilizando la orden COBRADA intacta (2x35 + 35 envío = 105.00)
        $gerente = Usuario::factory()->create();
        $gerente->assignRole('gerente');
        Sanctum::actingAs($gerente);
        $this->getJson('/api/v1/finanzas/reportes/resumen?desde=2026-05-10&hasta=2026-05-10')
            ->assertOk()
            ->assertJsonPath('data.pnl.ventas_totales_mxn', '105.00');

        // Avanzar estado operativo: en_cocina -> lista -> en_reparto -> entregada
        Sanctum::actingAs($cajero);
        $this->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", ['estado_operativo' => 'lista'])
            ->assertOk()
            ->assertJsonPath('data.estado_operativo', 'lista');

        $this->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", ['estado_operativo' => 'en_reparto'])
            ->assertOk()
            ->assertJsonPath('data.estado_operativo', 'en_reparto');

        $this->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", ['estado_operativo' => 'entregada'])
            ->assertOk()
            ->assertJsonPath('data.estado_operativo', 'entregada');

        // Transición después de entregada debe fallar con 409
        $this->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", ['estado_operativo' => 'en_cocina'])
            ->assertStatus(409);

        Queue::assertPushedOn('whatsapp', NotificarWhatsAppOrdenJob::class, static fn (NotificarWhatsAppOrdenJob $j): bool => $j->waId === '527351110033' && str_contains($j->mensaje, 'está listo'));
        Queue::assertPushedOn('whatsapp', NotificarWhatsAppOrdenJob::class, static fn (NotificarWhatsAppOrdenJob $j): bool => $j->waId === '527351110033' && str_contains($j->mensaje, 'va en camino'));
    }

    public function test_flujo_e2e_comer_aqui_y_bloqueo_de_en_reparto(): void
    {
        $pngBytes = base64_decode($this->png1x1, true);
        Http::fake([
            'https://graph.facebook.com/*/media_ca_1' => Http::response(['url' => 'https://lookaside.fbsbx.com/wa/mca1'], 200),
            'https://lookaside.fbsbx.com/*' => Http::response($pngBytes !== false ? $pngBytes : '', 200, ['Content-Type' => 'image/png']),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
        ]);
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);

        [$cajero] = $this->openShiftWithCatalog();
        $waId = '5217351110044';

        $this->sendWebhookText($waId, 'wamid.ca.1', '3 tacos birria', 'Elena');
        $this->sendWebhookInteractive($waId, 'wamid.ca.2', 'button_reply', 'btn_finalizar', 'Finalizar pedido', 'Elena');
        $this->sendWebhookInteractive($waId, 'wamid.ca.3', 'button_reply', 'btn_comer_aqui', 'Comer aquí', 'Elena');
        $this->sendWebhookInteractive($waId, 'wamid.ca.4', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Elena');
        $this->sendWebhookImage($waId, 'wamid.ca.5', 'media_ca_1', '', 'Elena');

        /** @var Orden $orden */
        $orden = Orden::query()->with('contactoWhatsapp')->firstOrFail();
        $this->assertSame('COMER_AQUI', $orden->contactoWhatsapp?->tipo_entrega);

        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/validar-pago", ['tiempo_estimado_min' => 15])
            ->assertOk()
            ->assertJsonPath('data.estado.codigo', 'COBRADA')
            ->assertJsonPath('data.estado_operativo', 'en_cocina')
            ->assertJsonPath('data.contacto_whatsapp.tipo_entrega', 'COMER_AQUI');

        Queue::assertPushedOn('whatsapp', NotificarWhatsAppOrdenJob::class, static fn (NotificarWhatsAppOrdenJob $j): bool => $j->waId === '527351110044' && str_contains($j->mensaje, 'Comer aquí'));

        $this->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", ['estado_operativo' => 'lista'])
            ->assertOk();

        // COMER_AQUI no puede pasar a en_reparto
        $this->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", ['estado_operativo' => 'en_reparto'])
            ->assertStatus(422);

        // Puede pasar directo a entregada
        $this->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", ['estado_operativo' => 'entregada'])
            ->assertOk()
            ->assertJsonPath('data.estado_operativo', 'entregada');
    }

    public function test_rechazar_pago_con_cancelar_orden_limpia_sesion_y_comprobante_tardio_no_adjunta(): void
    {
        $pngBytes = base64_decode($this->png1x1, true);
        Http::fake([
            'https://graph.facebook.com/*/media_cancel_*' => Http::response(['url' => 'https://lookaside.fbsbx.com/wa/mc1'], 200),
            'https://lookaside.fbsbx.com/*' => Http::response($pngBytes !== false ? $pngBytes : '', 200, ['Content-Type' => 'image/png']),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
        ]);
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);

        [$cajero] = $this->openShiftWithCatalog();
        $waId = '5217351110055';

        $this->sendWebhookText($waId, 'wamid.rc.1', '1 taco birria', 'Carlos');
        $this->sendWebhookInteractive($waId, 'wamid.rc.2', 'button_reply', 'btn_pickup', 'Recoger en local', 'Carlos');
        $this->sendWebhookInteractive($waId, 'wamid.rc.3', 'button_reply', 'btn_confirmar_orden', 'Ver datos de pago', 'Carlos');
        $this->sendWebhookImage($waId, 'wamid.rc.4', 'media_cancel_1', '', 'Carlos');

        /** @var Orden $orden */
        $orden = Orden::query()->firstOrFail();

        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/rechazar-pago", [
            'motivo_rechazo' => 'Comprobante falso',
            'cancelar_orden' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.estado.codigo', 'CANCELADA')
            ->assertJsonPath('data.estado_operativo', 'cancelada')
            ->assertJsonPath('data.expira_en', null);

        /** @var WhatsAppSessionRepository $sessions */
        $sessions = app(WhatsAppSessionRepository::class);
        $this->assertSame('inicio', $sessions->load($waId)['state']);
        $this->assertNull($sessions->load($waId)['pending_orden_id']);

        // Simula comprobante tardío llegando cuando la orden ya fue cancelada
        $sessions->resetForResendComprobante($waId, $orden->id, 'MUNECO-0000', 'RECOGER', 'Carlos');
        Queue::fake([EnviarPushOrdenNuevaJob::class]);
        $this->sendWebhookImage($waId, 'wamid.rc.5', 'media_cancel_2', '', 'Carlos');

        $this->assertSame(1, $orden->comprobantesPago()->count());
        Queue::assertNotPushed(EnviarPushOrdenNuevaJob::class);
        $this->assertSame('inicio', $sessions->load($waId)['state']);
    }

    public function test_envios_desactivados_ofrece_dos_botones_recoger_y_comer_aqui(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);

        ConfiguracionParametro::query()->where('llave', 'bot.envios_activos')->update(['valor' => 'false']);
        app(ConfiguracionService::class)->invalidateCache(true);

        $this->openShiftWithCatalog();
        $waId = '5217351110066';

        $this->sendWebhookText($waId, 'wamid.nd.1', '1 taco birria', 'Rosa');
        $this->sendWebhookInteractive($waId, 'wamid.nd.2', 'button_reply', 'btn_finalizar', 'Finalizar pedido', 'Rosa');

        Http::assertSent(static function (ClientRequest $req): bool {
            $buttons = $req->data()['interactive']['action']['buttons'] ?? [];
            $ids = array_map(static fn (array $b): string => (string) ($b['reply']['id'] ?? ''), $buttons);

            return $ids === ['btn_pickup', 'btn_comer_aqui'];
        });
    }

    /**
     * @return array{0: Usuario, 1: Terminal}
     */
    private function openShiftWithCatalog(): array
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

        $cat = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Birria', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horario->id);

        $taco = Producto::query()->create([
            'sku' => 'BIR-TACO-041',
            'nombre' => 'Taco de Birria',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $taco->categorias()->attach($cat->id);
        $menu->productos()->attach($taco->id, ['orden_display' => 1, 'activo' => true]);

        return [$cajero, $terminal];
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
