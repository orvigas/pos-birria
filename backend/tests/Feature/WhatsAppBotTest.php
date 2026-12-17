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
        $this->seed(PosBaseSeeder::class);

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.phone_number_id', $this->phoneNumberId);
        config()->set('whatsapp.access_token', 'EAAG_test_token');
        config()->set('whatsapp.app_secret', $this->appSecret);
        config()->set('whatsapp.verify_token', $this->verifyToken);
        config()->set('whatsapp.terminal_codigo', 'CAJA-01');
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

        // Sin firma -> 401
        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)
            ->assertUnauthorized();

        // Firma inválida -> 403
        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalida',
        ], $body)->assertForbidden();

        // Firma válida -> 200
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

    public function test_flujo_completo_interactivo_con_combo_crea_orden_abierta_sin_enviar_plantilla(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([EnviarPushOrdenNuevaJob::class]);

        // Abrir turno en CAJA-01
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

        // Sembrar menú + categoría + combo con grupo de opciones
        $cat = Categoria::query()->create(['nombre' => 'Combos', 'orden_display' => 1, 'activo' => true]);
        $menu = Menu::query()->create(['nombre' => 'Menú Birria', 'orden_display' => 1, 'activo' => true]);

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

        // 1. Saludo -> botones de bienvenida
        $this->sendWebhookText($waId, 'wamid.step.1', 'hola', 'Juan Pérez');
        // Deduplicación: repetir mismo wamid no debe enviar otro mensaje
        $this->sendWebhookText($waId, 'wamid.step.1', 'hola', 'Juan Pérez');

        // 2. Ver menú -> lista de categorías
        $this->sendWebhookInteractive($waId, 'wamid.step.2', 'button_reply', 'btn_ver_menu', 'Ver Menú', 'Juan Pérez');
        // 3. Elegir categoría -> lista de productos
        $this->sendWebhookInteractive($waId, 'wamid.step.3', 'list_reply', "cat_{$cat->id}", 'Combos', 'Juan Pérez');
        // 4. Elegir combo -> opciones de grupo
        $this->sendWebhookInteractive($waId, 'wamid.step.4', 'list_reply', "prod_{$menu->id}_{$combo->id}", 'Combo Muñeco', 'Juan Pérez');
        // 5. Elegir bebida del combo -> acciones de carrito
        $this->sendWebhookInteractive($waId, 'wamid.step.5', 'list_reply', "opt_{$grupo->id}_{$agua->id}", 'Agua de Horchata', 'Juan Pérez');
        // 6. Finalizar -> elegir tipo de entrega
        $this->sendWebhookInteractive($waId, 'wamid.step.6', 'button_reply', 'btn_finalizar', 'Finalizar pedido', 'Juan Pérez');
        // 7. A domicilio -> solicita dirección
        $this->sendWebhookInteractive($waId, 'wamid.step.7', 'button_reply', 'btn_domicilio', 'A domicilio', 'Juan Pérez');
        // 8. Dirección -> resumen con botón Confirmar
        $this->sendWebhookText($waId, 'wamid.step.8', 'Calle Hidalgo 45, Col. Centro', 'Juan Pérez');
        // 9. Confirmar -> crea orden ABIERTA en pos.ordenes
        $this->sendWebhookInteractive($waId, 'wamid.step.9', 'button_reply', 'btn_confirmar_orden', 'Confirmar pedido', 'Juan Pérez');

        $this->assertDatabaseCount('pos.ordenes', 1);

        /** @var Orden $orden */
        $orden = Orden::query()->with(['estado', 'canalVenta', 'items.componentes'])->firstOrFail();
        $this->assertSame('ABIERTA', $orden->estado->codigo);
        $this->assertSame('WHATSAPP', $orden->canalVenta->codigo);
        $this->assertSame('180.00', (string) $orden->total_mxn);
        $this->assertStringContainsString('Juan Pérez', (string) $orden->referencia_cliente);
        $this->assertStringContainsString('Calle Hidalgo 45', (string) $orden->notas);
        $this->assertCount(1, $orden->items);
        $this->assertCount(1, $orden->items[0]->componentes);

        // Verifica que se despachó el Job de Web Push al cajero
        Queue::assertPushedOn('push', EnviarPushOrdenNuevaJob::class, static fn (EnviarPushOrdenNuevaJob $job): bool => $job->ordenId === $orden->id);

        // Verifica que NUNCA se envió ninguna plantilla (template) de pago de Meta ni mensaje a terceros
        $recorded = Http::recorded();
        $this->assertCount(9, $recorded); // 9 pasos (el duplicado wamid.step.1 fue ignorado)
        foreach ($recorded as [$req, $res]) {
            $data = $req->data();
            $this->assertNotSame('template', $data['type'] ?? null);
            $this->assertSame('525512345678', $data['to'] ?? null);
        }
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

        $raw = (string) json_encode($payload);
        $sig = 'sha256='.hash_hmac('sha256', $raw, $this->appSecret);

        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $raw)->assertOk();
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

        $raw = (string) json_encode($payload);
        $sig = 'sha256='.hash_hmac('sha256', $raw, $this->appSecret);

        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $raw)->assertOk();
    }
}
