<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\ReglaUpsell;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushOrdenNuevaJob;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use App\Modules\WhatsApp\Models\WhatsappUpsellEvento;
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\BirriaCatalogoSeeder;
use Database\Seeders\CatalogoBaseSeeder;
use Database\Seeders\ConfiguracionBaseSeeder;
use Database\Seeders\PosBaseSeeder;
use Database\Seeders\ReglasUpsellSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppTkt042Test extends TestCase
{
    use RefreshDatabase;

    private const WA = '5217351110042';

    private string $appSecret = 'test_meta_app_secret_042';

    private string $phoneNumberId = '109876543210';

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Domingo 11:00: menú Birria de fin de semana vigente
        $this->travelTo(CarbonImmutable::create(2026, 5, 10, 11, 0, 0, 'America/Mexico_City'));

        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(CatalogoBaseSeeder::class);
        $this->seed(PosBaseSeeder::class);
        $this->seed(ConfiguracionBaseSeeder::class);
        $this->seed(BirriaCatalogoSeeder::class);

        ConfiguracionParametro::query()->where('llave', 'pagos.banco')->update(['valor' => 'BBVA']);
        ConfiguracionParametro::query()->where('llave', 'pagos.titular')->update(['valor' => 'Birriería El Muñeco']);
        ConfiguracionParametro::query()->where('llave', 'pagos.clabe')->update(['valor' => '012345678901234567']);
        ConfiguracionParametro::query()->where('llave', 'bot.debounce_segundos')->update(['valor' => '0']);
        app(ConfiguracionService::class)->invalidateCache(true);

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.phone_number_id', $this->phoneNumberId);
        config()->set('whatsapp.access_token', 'EAAG_test_token');
        config()->set('whatsapp.app_secret', $this->appSecret);
        config()->set('whatsapp.terminal_codigo', 'CAJA-01');
        config()->set('queue.default', 'sync');

        Cache::flush();
        Queue::fake([EnviarPushOrdenNuevaJob::class, NotificarWhatsAppOrdenJob::class]);
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        $this->openShift();
    }

    public function test_comida_sin_bebida_ofrece_agua_y_al_aceptar_se_atribuye_a_la_orden(): void
    {
        $this->text('2 taco de birria');
        $this->button('btn_finalizar');

        $this->assertSame(['btn_upsell_si', 'btn_upsell_no'], $this->lastButtonIds());
        $titles = array_column(array_column($this->lastButtons(), 'reply'), 'title');
        $this->assertSame(['Sí, agregar ($25)', 'No, continuar'], $titles);
        $this->assertDatabaseHas('pos.whatsapp_upsell_eventos', ['respuesta' => 'ofrecida', 'orden_id' => null]);

        $this->button('btn_upsell_si');
        $this->assertContains('btn_pickup', $this->lastButtonIds());
        $this->assertContains($this->productoId('Agua Fresca 1/2 Litro'), array_column($this->cart(), 'producto_id'));

        $this->button('btn_pickup');
        $this->button('btn_confirmar_orden');

        $orden = Orden::query()->firstOrFail();
        $evento = WhatsappUpsellEvento::query()->firstOrFail();
        $this->assertSame('aceptada', $evento->respuesta);
        $this->assertSame($orden->id, $evento->orden_id);
    }

    public function test_rechazo_avanza_y_no_vuelve_a_ofrecer_hasta_vaciar_el_carrito(): void
    {
        $this->text('1 taco de birria');
        $this->button('btn_finalizar');
        $this->button('btn_upsell_no');
        $this->assertContains('btn_pickup', $this->lastButtonIds());
        $this->assertCount(1, $this->cart());

        $this->button('btn_finalizar');
        $this->assertContains('btn_pickup', $this->lastButtonIds());

        $this->button('btn_vaciar_carrito');
        $this->text('1 taco de birria');
        $this->button('btn_finalizar');
        $this->assertSame(['btn_upsell_si', 'btn_upsell_no'], $this->lastButtonIds());
    }

    public function test_texto_libre_en_la_sugerencia_avanza_a_la_entrega(): void
    {
        $this->text('1 taco de birria');
        $this->button('btn_finalizar');
        $this->text('asi esta bien');

        $this->assertContains('btn_pickup', $this->lastButtonIds());
        $this->assertDatabaseHas('pos.whatsapp_upsell_eventos', ['respuesta' => 'rechazada']);
    }

    public function test_un_si_escrito_agrega_el_producto(): void
    {
        $this->text('1 taco de birria');
        $this->button('btn_finalizar');
        $this->text('Sí, por favor');

        $this->assertContains($this->productoId('Agua Fresca 1/2 Litro'), array_column($this->cart(), 'producto_id'));
        $this->assertDatabaseHas('pos.whatsapp_upsell_eventos', ['respuesta' => 'aceptada']);
    }

    public function test_con_bebida_sugiere_consome_salvo_que_ya_vaya_incluido(): void
    {
        $this->text('1 taco de birria, 1 refresco');
        $this->button('btn_finalizar');
        $this->assertSame(['btn_upsell_si', 'btn_upsell_no'], $this->lastButtonIds());
        $this->assertSame($this->productoId('Consomé (sin carne)'), WhatsappUpsellEvento::query()->firstOrFail()->producto_id);

        $this->button('btn_vaciar_carrito');
        $this->text('1 taco de birria, 1 orden de 3 quesabirrias, 1 refresco');
        $this->button('btn_finalizar');
        $this->assertContains('btn_pickup', $this->lastButtonIds());
        $this->assertDatabaseCount('pos.whatsapp_upsell_eventos', 1);
    }

    public function test_omite_agotados_y_respeta_el_interruptor(): void
    {
        Producto::query()->where('nombre', 'Agua Fresca 1/2 Litro')->update(['agotado_hoy' => true]);
        $this->text('1 taco de birria');
        $this->button('btn_finalizar');
        $this->assertSame($this->productoId('Consomé (sin carne)'), WhatsappUpsellEvento::query()->firstOrFail()->producto_id);

        ConfiguracionParametro::query()->where('llave', 'bot.upsell_activo')->update(['valor' => 'false']);
        app(ConfiguracionService::class)->invalidateCache(true);
        $this->button('btn_vaciar_carrito');
        $this->text('1 taco de birria');
        $this->button('btn_finalizar');
        $this->assertContains('btn_pickup', $this->lastButtonIds());
    }

    public function test_seeder_de_reglas_es_idempotente_y_no_revive_reglas_borradas(): void
    {
        $total = ReglaUpsell::query()->count();
        $this->assertGreaterThanOrEqual(3, $total);

        ReglaUpsell::query()->orderBy('id')->firstOrFail()->delete();
        $this->seed(ReglasUpsellSeeder::class);

        $this->assertSame($total - 1, ReglaUpsell::query()->count());
    }

    public function test_crud_de_reglas_con_permisos_y_conversion(): void
    {
        $this->text('1 taco de birria');
        $this->button('btn_finalizar');
        $this->button('btn_upsell_si');

        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        Sanctum::actingAs($cajero);
        $this->postJson('/api/v1/catalogo/reglas-upsell', [])->assertForbidden();

        $admin = Usuario::factory()->create();
        $admin->assignRole('administrador');
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/catalogo/reglas-upsell')
            ->assertOk()
            ->assertJsonPath('meta.conversion_30d.ofrecidas', 1)
            ->assertJsonPath('meta.conversion_30d.aceptadas', 1)
            ->assertJsonPath('meta.conversion_30d.tasa_pct', 100);

        $combo = Producto::query()->where('tipo', 'combo')->firstOrFail();
        $taco = $this->productoId('Taco de Birria');
        $cafe = $this->productoId('Café de Olla');

        // origen doble, sin origen y sugerido combo se rechazan
        $base = ['producto_sugerido_id' => $cafe, 'mensaje_corto' => '¿Un café de olla?', 'prioridad' => 5];
        $this->postJson('/api/v1/catalogo/reglas-upsell', $base)->assertUnprocessable();
        $this->postJson('/api/v1/catalogo/reglas-upsell', $base + ['producto_origen_id' => $taco, 'categoria_origen_id' => 1])->assertUnprocessable();
        $this->postJson('/api/v1/catalogo/reglas-upsell', ['producto_sugerido_id' => $combo->id, 'producto_origen_id' => $taco] + $base)->assertUnprocessable();

        $id = $this->postJson('/api/v1/catalogo/reglas-upsell', $base + ['producto_origen_id' => $taco, 'exclusion_ids' => [$this->productoId('Refresco')]])
            ->assertCreated()
            ->assertJsonPath('data.producto_sugerido.nombre', 'Café de Olla')
            ->json('data.id');

        $this->putJson("/api/v1/catalogo/reglas-upsell/{$id}", ['activo' => false, 'exclusion_ids' => []])
            ->assertOk()
            ->assertJsonPath('data.activo', false)
            ->assertJsonPath('data.exclusion_ids', []);

        $categoria = Producto::query()->findOrFail($taco)->categorias()->firstOrFail()->id;
        $this->postJson('/api/v1/catalogo/reglas-upsell', $base + ['categoria_origen_id' => $categoria])
            ->assertCreated()
            ->assertJsonPath('data.categoria_origen.id', $categoria);

        $this->deleteJson("/api/v1/catalogo/reglas-upsell/{$id}")->assertNoContent();
        $this->assertSoftDeleted('catalogo.reglas_upsell', ['id' => $id], null, 'eliminado_en');
    }

    private function openShift(): void
    {
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        $horarioId = (int) \DB::table('catalogo.horarios')->where('nombre', 'Fin de semana (8:30-15:00)')->value('id');
        TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $cajero->id,
            'horario_id' => $horarioId,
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

    /** @return list<array<string, mixed>> */
    private function lastButtons(): array
    {
        $recorded = Http::recorded(static fn (ClientRequest $r): bool => isset($r->data()['interactive']['action']['buttons']));

        return $recorded->last()[0]->data()['interactive']['action']['buttons'];
    }

    /** @return list<string> */
    private function lastButtonIds(): array
    {
        return array_column(array_column($this->lastButtons(), 'reply'), 'id');
    }

    private function text(string $body): void
    {
        $this->send(['type' => 'text', 'text' => ['body' => $body]]);
    }

    private function button(string $id): void
    {
        $this->send(['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => $id, 'title' => $id]]]);
    }

    /** @param array<string, mixed> $message */
    private function send(array $message): void
    {
        $raw = (string) json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [['id' => 'WABA_1', 'changes' => [['field' => 'messages', 'value' => [
                'metadata' => ['phone_number_id' => $this->phoneNumberId],
                'contacts' => [['wa_id' => self::WA, 'profile' => ['name' => 'Cliente']]],
                'messages' => [['from' => self::WA, 'id' => 'wamid.042.'.(++$this->seq), 'timestamp' => (string) time()] + $message],
            ]]]]],
        ]);

        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, $this->appSecret),
        ], $raw)->assertOk();
    }
}
