<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Modificador;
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
use Database\Seeders\BirriaCatalogoSeeder;
use Database\Seeders\CatalogoBaseSeeder;
use Database\Seeders\ConfiguracionBaseSeeder;
use Database\Seeders\PosBaseSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppTkt043Test extends TestCase
{
    use RefreshDatabase;

    private const WA = '5217351110043';

    private string $appSecret = 'test_meta_app_secret_043';

    private string $phoneNumberId = '109876543210';

    private int $seq = 0;

    /** @var array<string, mixed> Respuesta simulada de la IA */
    private array $ia = ['status' => 200, 'intent' => 'otro', 'items' => []];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::create(2026, 5, 10, 11, 0, 0, 'America/Mexico_City'));

        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(CatalogoBaseSeeder::class);
        $this->seed(PosBaseSeeder::class);
        $this->seed(ConfiguracionBaseSeeder::class);
        $this->seed(BirriaCatalogoSeeder::class);

        $this->config('pagos.banco', 'BBVA');
        $this->config('pagos.titular', 'Birriería El Muñeco');
        $this->config('pagos.clabe', '012345678901234567');
        $this->config('bot.debounce_segundos', '0');
        $this->config('bot.upsell_activo', 'false');

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.phone_number_id', $this->phoneNumberId);
        config()->set('whatsapp.access_token', 'EAAG_test_token');
        config()->set('whatsapp.app_secret', $this->appSecret);
        config()->set('whatsapp.terminal_codigo', 'CAJA-01');
        config()->set('whatsapp.nlu_base_url', 'https://openrouter.ai/api/v1');
        config()->set('whatsapp.nlu_api_key', 'sk-test');
        config()->set('queue.default', 'sync');

        Cache::flush();
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200),
            'https://openrouter.ai/*' => fn () => Http::response(
                ['choices' => [['message' => ['content' => json_encode(['intent' => $this->ia['intent'], 'items' => $this->ia['items']])]]]],
                $this->ia['status'],
            ),
        ]);
        $this->openShift();
    }

    public function test_extras_y_notas_llegan_al_total_y_a_la_orden(): void
    {
        $this->turnoEntreSemana();
        $this->text('2 molotes de queso con extra queso, 1 chesco sin hielo');
        $cart = $this->cart();
        $this->assertSame([2, 1], array_column($cart, 'cantidad'));
        $this->assertStringContainsString('Total: $100.00', $this->lastBody());
        $this->assertStringContainsString('Extra de queso', $this->lastBody());
        $this->assertStringContainsString('sin hielo', $this->lastBody());

        $this->button('btn_pickup');
        $this->button('btn_confirmar_orden');

        $orden = Orden::query()->with('items.modificadores')->firstOrFail();
        $this->assertSame('100.00', (string) $orden->total_mxn);
        $this->assertCount(1, $orden->items->firstWhere('nombre_snapshot', 'Molote de Queso')->modificadores);
        $this->assertSame('sin hielo', $orden->items->firstWhere('nombre_snapshot', 'Refresco')->notas);
    }

    public function test_elegir_un_molote_por_lista_ofrece_el_extra(): void
    {
        $molote = $this->productoId('Molote de Queso');
        $this->turnoEntreSemana();
        $this->button('btn_ver_menu');
        $this->list('cat_'.Producto::query()->findOrFail($molote)->categorias()->value('catalogo.categorias.id'));
        $this->list("prod_0_{$molote}");

        $buttons = $this->lastButtons();
        $this->assertSame('Extra queso (+$5)', $buttons[0]['reply']['title']);
        $this->button($buttons[0]['reply']['id']);

        $cart = $this->cart();
        $this->assertCount(1, $cart);
        $this->assertSame(Modificador::query()->where('nombre', 'Extra de queso')->value('id'), $cart[0]['modificadores'][0]['id']);
    }

    public function test_estatus_horario_y_quitar_producto(): void
    {
        $this->text('1 taco de birria, 2 chescos');
        $this->text('quita el refresco');
        $this->assertSame([$this->productoId('Taco de Birria')], array_column($this->cart(), 'producto_id'));

        $this->text('a que hora cierran');
        $this->assertStringContainsString('Horarios', $this->lastBody());
        $this->assertStringContainsString('Cuautla', $this->lastBody());

        $this->button('btn_pickup');
        $this->button('btn_confirmar_orden');
        $this->text('como va mi pedido');
        $this->assertStringContainsString((string) Orden::query()->firstOrFail()->folio, $this->lastBody());
    }

    public function test_la_ia_no_se_llama_si_esta_apagada_o_php_entiende(): void
    {
        $this->text('algo rarisimo que nadie entiende');
        $this->assertSame(0, $this->llamadasIa());

        $this->config('bot.nlu_ia_activo', 'true');
        $this->text('2 tacos de birria');
        $this->assertSame(0, $this->llamadasIa());
    }

    public function test_la_ia_resuelve_lo_que_php_no_y_respeta_privacidad(): void
    {
        $this->config('bot.nlu_ia_activo', 'true');
        $this->config('bot.nlu_ia_modelo_respaldo', 'proveedor/respaldo');
        $taco = $this->productoId('Taco de Birria');
        $this->ia['intent'] = 'pedido';
        $this->ia['items'] = [
            ['producto_id' => $taco, 'cantidad' => 3, 'modificador_ids' => [999], 'notas' => 'doradito'],
            ['producto_id' => 999999, 'cantidad' => 1, 'modificador_ids' => [], 'notas' => null],
        ];

        $this->text('unos cositos de carne para tres, mi cel 7351234567');

        $cart = $this->cart();
        $this->assertSame([$taco], array_column($cart, 'producto_id'));
        $this->assertSame(3, $cart[0]['cantidad']);
        $this->assertSame([], $cart[0]['modificadores']);

        Http::assertSent(static function (ClientRequest $r): bool {
            if (! str_contains($r->url(), 'openrouter.ai')) {
                return false;
            }
            $body = (string) json_encode($r->data());

            return $r['models'] === ['google/gemini-3.5-flash-lite', 'proveedor/respaldo']
                && $r['provider'] === ['require_parameters' => true, 'data_collection' => 'deny', 'zdr' => true]
                && $r['response_format']['json_schema']['strict'] === true
                && ! str_contains($body, '7351234567')
                && ! str_contains($body, '5217351110043');
        });
    }

    public function test_el_subdominio_de_openrouter_conserva_la_privacidad(): void
    {
        config()->set('whatsapp.nlu_base_url', 'https://eu.openrouter.ai/api/v1');
        $this->config('bot.nlu_ia_activo', 'true');
        $this->text('zzz incomprensible');

        Http::assertSent(static fn (ClientRequest $r): bool => str_contains($r->url(), 'eu.openrouter.ai') && $r['provider']['data_collection'] === 'deny');
    }

    public function test_no_envia_temperature_porque_descarta_los_endpoints_sin_retencion(): void
    {
        $this->config('bot.nlu_ia_activo', 'true');
        $this->text('zzz incomprensible');

        Http::assertSent(static fn (ClientRequest $r): bool => str_contains($r->url(), 'chat/completions') && ! array_key_exists('temperature', $r->data()));
    }

    public function test_tres_fallos_abren_el_circuit_breaker(): void
    {
        $this->config('bot.nlu_ia_activo', 'true');
        $this->ia['status'] = 500;

        foreach (range(1, 4) as $i) {
            $this->text("zzz incomprensible {$i}");
        }

        $this->assertSame(3, $this->llamadasIa());
    }

    public function test_probar_modelo_desde_admin(): void
    {
        $this->ia['intent'] = 'pedido';
        $this->ia['items'] = [['producto_id' => $this->productoId('Refresco'), 'cantidad' => 1, 'modificador_ids' => [], 'notas' => null]];

        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        Sanctum::actingAs($cajero);
        $this->postJson('/api/v1/configuracion/bot-nlu/probar', ['modelo' => 'a/b'])->assertForbidden();

        $admin = Usuario::factory()->create();
        $admin->assignRole('administrador');
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/configuracion/bot-nlu/probar', ['modelo' => 'a/b', 'texto' => 'un chesco'])
            ->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.items.0.nombre', 'Refresco');

        $this->ia['status'] = 402;
        $this->postJson('/api/v1/configuracion/bot-nlu/probar', ['modelo' => 'a/b'])
            ->assertOk()
            ->assertJsonPath('data.ok', false)
            ->assertJsonPath('data.error', 'Saldo o límite de la llave agotado (HTTP 402).');

        config()->set('whatsapp.nlu_api_key', '');
        $this->postJson('/api/v1/configuracion/bot-nlu/probar', ['modelo' => 'a/b'])
            ->assertOk()
            ->assertJsonPath('data.ok', false);
    }

    /** Los molotes se sirven de martes a viernes. */
    private function turnoEntreSemana(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 5, 12, 11, 0, 0, 'America/Mexico_City'));
        TurnoCaja::query()->firstOrFail()->update([
            'horario_id' => (int) \DB::table('catalogo.horarios')->where('nombre', 'Martes a Viernes')->value('id'),
        ]);
    }

    private function config(string $llave, string $valor): void
    {
        ConfiguracionParametro::query()->where('llave', $llave)->firstOrFail()->update(['valor' => $valor]);
        app(ConfiguracionService::class)->invalidateCache(true);
    }

    private function openShift(): void
    {
        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        TurnoCaja::query()->create([
            'terminal_id' => Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail()->id,
            'usuario_apertura_id' => $cajero->id,
            'horario_id' => (int) \DB::table('catalogo.horarios')->where('nombre', 'Fin de semana (8:30-15:00)')->value('id'),
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);
    }

    private function productoId(string $nombre): int
    {
        return Producto::query()->where('nombre', $nombre)->firstOrFail()->id;
    }

    /** @return list<array<string, mixed>> */
    private function cart(): array
    {
        return app(WhatsAppSessionRepository::class)->load(self::WA)['cart'];
    }

    private function llamadasIa(): int
    {
        return Http::recorded(static fn (ClientRequest $r): bool => str_contains($r->url(), 'openrouter.ai'))->count();
    }

    private function lastBody(): string
    {
        $data = Http::recorded(static fn (ClientRequest $r): bool => str_contains($r->url(), 'graph.facebook.com'))->last()[0]->data();

        return (string) ($data['interactive']['body']['text'] ?? $data['text']['body'] ?? '');
    }

    /** @return list<array<string, mixed>> */
    private function lastButtons(): array
    {
        return Http::recorded(static fn (ClientRequest $r): bool => isset($r->data()['interactive']['action']['buttons']))
            ->last()[0]->data()['interactive']['action']['buttons'];
    }

    private function text(string $body): void
    {
        $this->send(['type' => 'text', 'text' => ['body' => $body]]);
    }

    private function button(string $id): void
    {
        $this->send(['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => $id, 'title' => $id]]]);
    }

    private function list(string $id): void
    {
        $this->send(['type' => 'interactive', 'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => $id, 'title' => $id]]]);
    }

    /** @param array<string, mixed> $message */
    private function send(array $message): void
    {
        $raw = (string) json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [['id' => 'WABA_1', 'changes' => [['field' => 'messages', 'value' => [
                'metadata' => ['phone_number_id' => $this->phoneNumberId],
                'contacts' => [['wa_id' => self::WA, 'profile' => ['name' => 'Cliente']]],
                'messages' => [['from' => self::WA, 'id' => 'wamid.043.'.(++$this->seq), 'timestamp' => (string) time()] + $message],
            ]]]]],
        ]);

        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, $this->appSecret),
        ], $raw)->assertOk();
    }
}
