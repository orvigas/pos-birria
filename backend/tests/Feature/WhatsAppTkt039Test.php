<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\ProcesarMensajeWhatsAppJob;
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use App\Modules\WhatsApp\Services\WhatsAppConversationService;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogoBaseSeeder;
use Database\Seeders\ConfiguracionBaseSeeder;
use Database\Seeders\PosBaseSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppTkt039Test extends TestCase
{
    use RefreshDatabase;

    private string $appSecret = 'test_meta_app_secret_039';

    private string $phoneNumberId = '109876543210';

    protected function setUp(): void
    {
        parent::setUp();

        // Fijar reloj dentro de horario operativo (11:00 America/Mexico_City)
        $this->travelTo(CarbonImmutable::create(2026, 5, 10, 11, 0, 0, 'America/Mexico_City'));

        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(CatalogoBaseSeeder::class);
        $this->seed(PosBaseSeeder::class);
        $this->seed(ConfiguracionBaseSeeder::class);

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.phone_number_id', $this->phoneNumberId);
        config()->set('whatsapp.access_token', 'EAAG_test_token');
        config()->set('whatsapp.app_secret', $this->appSecret);
        config()->set('whatsapp.terminal_codigo', 'CAJA-01');
        config()->set('queue.default', 'sync');

        Cache::flush();
    }

    public function test_session_repository_normaliza_telefono_521_y_52_al_mismo_hash(): void
    {
        /** @var WhatsAppSessionRepository $repo */
        $repo = app(WhatsAppSessionRepository::class);

        $this->assertSame(
            $repo->phoneHash('5217351112233'),
            $repo->phoneHash('527351112233'),
        );

        $repo->resetForResendComprobante('527351112233', 99, 'MUNECO-1234', 'DOMICILIO', 'Ana');
        $loaded = $repo->load('5217351112233');

        $this->assertSame('esperando_comprobante', $loaded['state']);
        $this->assertSame(99, $loaded['pending_orden_id']);
        $this->assertSame('MUNECO-1234', $loaded['referencia_pago']);
    }

    public function test_debounce_agrupa_rafaga_de_3_textos_en_una_sola_respuesta(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([ProcesarMensajeWhatsAppJob::class]);

        [$horario] = $this->openShift('08:00:00', '16:00:00');
        $cat = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Birria', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horario->id);

        foreach ([['Taco de Birria', '35.00'], ['Consomé', '45.00'], ['Refresco', '30.00']] as $i => [$nombre, $precio]) {
            $prod = Producto::query()->create([
                'sku' => "DEB-{$i}",
                'nombre' => $nombre,
                'tipo' => TipoProducto::Simple,
                'precio_base_mxn' => $precio,
                'tasa_iva' => '0.0000',
                'activo' => true,
            ]);
            $prod->categorias()->attach($cat->id);
            $menu->productos()->attach($prod->id, ['orden_display' => $i + 1, 'activo' => true]);
        }

        $waId = '5217352223344';
        $this->sendWebhookText($waId, 'wamid.burst.1', '2 tacos birria', 'Carlos');
        $this->sendWebhookText($waId, 'wamid.burst.2', '1 consome', 'Carlos');
        $this->sendWebhookText($waId, 'wamid.burst.3', '1 refresco', 'Carlos');

        $pushed = Queue::pushed(ProcesarMensajeWhatsAppJob::class);
        $this->assertCount(3, $pushed);

        /** @var WhatsAppConversationService $service */
        $service = app(WhatsAppConversationService::class);
        /** @var WhatsAppSessionRepository $sessions */
        $sessions = app(WhatsAppSessionRepository::class);

        // Ejecutar los 3 jobs: los 2 primeros salen en O(1), solo el 3ro procesa el texto unido
        foreach ($pushed as $job) {
            /** @var ProcesarMensajeWhatsAppJob $job */
            $this->assertNotNull($job->burstToken);
            $this->assertNotNull($job->delay);
            $job->handle($service, $sessions);
        }

        Http::assertSentCount(1);
        Http::assertSent(static function (ClientRequest $req): bool {
            $body = (string) ($req->data()['interactive']['body']['text'] ?? '');

            return str_contains($body, 'Taco de Birria')
                && str_contains($body, 'Consomé')
                && str_contains($body, 'Refresco');
        });
    }

    public function test_debounce_texto_seguido_de_boton_no_reprocesa_texto_viejo(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([ProcesarMensajeWhatsAppJob::class]);

        $waId = '5217352223355';
        $this->sendWebhookText($waId, 'wamid.int.1', 'hola', 'Luis');
        $this->sendWebhookInteractive($waId, 'wamid.int.2', 'button_reply', 'btn_horarios', 'Horarios', 'Luis');

        $pushed = Queue::pushed(ProcesarMensajeWhatsAppJob::class);
        $this->assertCount(2, $pushed);

        /** @var ProcesarMensajeWhatsAppJob $textJob */
        $textJob = $pushed[0];
        /** @var ProcesarMensajeWhatsAppJob $buttonJob */
        $buttonJob = $pushed[1];

        $this->assertNotNull($textJob->burstToken);
        $this->assertNull($buttonJob->burstToken);

        /** @var WhatsAppConversationService $service */
        $service = app(WhatsAppConversationService::class);
        /** @var WhatsAppSessionRepository $sessions */
        $sessions = app(WhatsAppSessionRepository::class);

        // El botón se ejecuta inmediato y luego despierta el job viejo de texto -> debe ignorarse
        $buttonJob->handle($service, $sessions);
        $textJob->handle($service, $sessions);

        Http::assertSentCount(1);
        Http::assertSent(static fn (ClientRequest $req): bool => ($req->data()['type'] ?? '') === 'text'
            && str_contains((string) ($req->data()['text']['body'] ?? ''), 'Horarios'));
    }

    public function test_menu_mas_de_16_productos_sin_truncamiento_y_paginacion_9_mas_1_en_listas_y_combos(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);

        [$horario] = $this->openShift('08:00:00', '16:00:00');
        $catAlimentos = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $catBebidas = Categoria::query()->where('nombre', 'Bebidas')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Completo', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horario->id);

        // 12 productos en Alimentos (1 agotado -> 11 disponibles) + 6 en Bebidas = 17 disponibles (>16)
        for ($i = 1; $i <= 12; $i++) {
            $p = Producto::query()->create([
                'sku' => "ALI-{$i}",
                'nombre' => "Platillo Birria Especial Número {$i}",
                'tipo' => TipoProducto::Simple,
                'precio_base_mxn' => '55.00',
                'tasa_iva' => '0.0000',
                'activo' => true,
                'agotado_hoy' => $i === 12,
            ]);
            $p->categorias()->attach($catAlimentos->id);
            $menu->productos()->attach($p->id, ['orden_display' => $i, 'activo' => true]);
        }

        for ($i = 1; $i <= 6; $i++) {
            $p = Producto::query()->create([
                'sku' => "BEB-{$i}",
                'nombre' => "Bebida Fresca Artesanal {$i}",
                'tipo' => TipoProducto::Simple,
                'precio_base_mxn' => '35.00',
                'tasa_iva' => '0.0000',
                'activo' => true,
            ]);
            $p->categorias()->attach($catBebidas->id);
            $menu->productos()->attach($p->id, ['orden_display' => 20 + $i, 'activo' => true]);
        }

        // Combo con 12 opciones (1 agotada -> 11 disponibles para paginar 9 + 1)
        $combo = Producto::query()->create([
            'sku' => 'CMB-PAG-1',
            'nombre' => 'Combo Familiar',
            'tipo' => TipoProducto::Combo,
            'precio_base_mxn' => '220.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $combo->categorias()->attach($catBebidas->id);
        $menu->productos()->attach($combo->id, ['orden_display' => 50, 'activo' => true]);

        $grupo = ComboGrupo::query()->create([
            'combo_producto_id' => $combo->id,
            'nombre' => 'Sabor a elegir',
            'cantidad_requerida' => 1,
            'orden_display' => 1,
        ]);

        for ($i = 1; $i <= 12; $i++) {
            $op = Producto::query()->create([
                'sku' => "OPT-{$i}",
                'nombre' => "Sabor Opción {$i}",
                'tipo' => TipoProducto::Simple,
                'precio_base_mxn' => '25.00',
                'tasa_iva' => '0.0000',
                'activo' => true,
                'agotado_hoy' => $i === 12,
            ]);
            $grupo->opciones()->attach($op->id, ['precio_extra_mxn' => '0.00', 'activo' => true]);
        }

        $waId = '5217353334455';

        // 1. Bienvenida "hola": envía texto completo agrupado por categoría + botones cortos
        $this->sendWebhookText($waId, 'wamid.menu.1', 'hola', 'Sofía');

        Http::assertSent(static function (ClientRequest $req): bool {
            $data = $req->data();
            if (($data['type'] ?? '') !== 'text') {
                return false;
            }
            $body = (string) ($data['text']['body'] ?? '');

            return str_contains($body, '*Alimentos*')
                && str_contains($body, '*Bebidas*')
                && str_contains($body, 'Platillo Birria Especial Número 11')
                && str_contains($body, 'Combo Familiar')
                && ! str_contains($body, 'Platillo Birria Especial Número 12'); // agotado excluido
        });

        Http::assertSent(static function (ClientRequest $req): bool {
            $data = $req->data();
            if (($data['interactive']['type'] ?? '') !== 'button') {
                return false;
            }
            $buttons = $data['interactive']['action']['buttons'] ?? [];
            if (count($buttons) !== 3) {
                return false;
            }
            $titles = array_map(static fn (array $b): string => (string) $b['reply']['title'], $buttons);
            foreach ($titles as $title) {
                if (mb_strlen($title) > 20) {
                    return false;
                }
            }

            return $titles === ['Elegir por lista', 'Horarios', 'Hablar con persona'];
        });

        // 2. Paginación 9 + 1 en sendProductsList (Alimentos tiene 11 disponibles)
        $this->sendWebhookInteractive($waId, 'wamid.menu.2', 'button_reply', 'btn_ver_menu', 'Elegir por lista', 'Sofía');
        $this->sendWebhookInteractive($waId, 'wamid.menu.3', 'list_reply', "cat_{$catAlimentos->id}", 'Alimentos', 'Sofía');

        Http::assertSent(static function (ClientRequest $req) use ($catAlimentos): bool {
            $rows = $req->data()['interactive']['action']['sections'][0]['rows'] ?? [];
            if (count($rows) !== 10) {
                return false;
            }
            $last = $rows[9];

            return ($last['id'] ?? '') === "cat_{$catAlimentos->id}_p_2"
                && ($last['title'] ?? '') === 'Ver más (pág. 2/2)';
        });

        // Avanzar a página 2 de productos
        $this->sendWebhookInteractive($waId, 'wamid.menu.4', 'list_reply', "cat_{$catAlimentos->id}_p_2", 'Ver más (pág. 2/2)', 'Sofía');

        Http::assertSent(static function (ClientRequest $req) use ($catAlimentos): bool {
            $rows = $req->data()['interactive']['action']['sections'][0]['rows'] ?? [];
            // 2 productos restantes (10 y 11) + fila "Ver más (pág. 1/2)"
            if (count($rows) !== 3) {
                return false;
            }

            return ($rows[2]['id'] ?? '') === "cat_{$catAlimentos->id}_p_1"
                && ($rows[2]['title'] ?? '') === 'Ver más (pág. 1/2)';
        });

        // 3. Paginación 9 + 1 en opciones de combo (11 disponibles, excluye opción 12 agotada)
        $this->sendWebhookInteractive($waId, 'wamid.menu.5', 'list_reply', "prod_{$menu->id}_{$combo->id}", 'Combo Familiar', 'Sofía');

        Http::assertSent(static function (ClientRequest $req) use ($grupo): bool {
            $rows = $req->data()['interactive']['action']['sections'][0]['rows'] ?? [];
            if (count($rows) !== 10) {
                return false;
            }

            return ($rows[9]['id'] ?? '') === "optpage_{$grupo->id}_2"
                && ($rows[9]['title'] ?? '') === 'Ver más (pág. 2/2)';
        });

        $this->sendWebhookInteractive($waId, 'wamid.menu.6', 'list_reply', "optpage_{$grupo->id}_2", 'Ver más (pág. 2/2)', 'Sofía');

        Http::assertSent(static function (ClientRequest $req) use ($grupo): bool {
            $rows = $req->data()['interactive']['action']['sections'][0]['rows'] ?? [];
            if (count($rows) !== 3) {
                return false;
            }

            return ($rows[2]['id'] ?? '') === "optpage_{$grupo->id}_1"
                && ($rows[2]['title'] ?? '') === 'Ver más (pág. 1/2)';
        });
    }

    public function test_endpoint_agotado_permisos_auditoria_sync_landing_crear_orden_409_y_cron(): void
    {
        [$horario, $cajero] = $this->openShift('08:00:00', '16:00:00');
        $gerente = Usuario::factory()->create();
        $gerente->assignRole('gerente');
        $admin = Usuario::factory()->create();
        $admin->assignRole('administrador');
        $sinPermiso = Usuario::factory()->create();

        $cat = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Birria', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horario->id);

        $taco = Producto::query()->create([
            'sku' => 'TACO-86',
            'nombre' => 'Taco de Birria 86',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $taco->categorias()->attach($cat->id);
        $menu->productos()->attach($taco->id, ['orden_display' => 1, 'activo' => true]);

        $consome = Producto::query()->create([
            'sku' => 'CONS-86',
            'nombre' => 'Consomé 86',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '45.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $consome->categorias()->attach($cat->id);
        $menu->productos()->attach($consome->id, ['orden_display' => 2, 'activo' => true]);

        $combo = Producto::query()->create([
            'sku' => 'CMB-86',
            'nombre' => 'Combo 86',
            'tipo' => TipoProducto::Combo,
            'precio_base_mxn' => '120.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $combo->componentesCombo()->attach($consome->id, ['cantidad' => 1]);
        $menu->productos()->attach($combo->id, ['orden_display' => 3, 'activo' => true]);

        // 1. Usuario sin permiso -> 403
        Sanctum::actingAs($sinPermiso);
        $this->patchJson("/api/v1/catalogo/productos/{$taco->id}/agotado", ['agotado_hoy' => true])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'PERMISO_DENEGADO');

        // 1b. Producto especial de sistema no puede marcarse como agotado -> 409
        $sysCustom = Producto::query()->where('sku', 'SYS-CUSTOM')->firstOrFail();
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/catalogo/productos/{$sysCustom->id}/agotado", ['agotado_hoy' => true])
            ->assertConflict()
            ->assertJsonPath('error_code', 'PRODUCTO_SISTEMA_PROTEGIDO');

        // 2. Cajero marca agotado_hoy = true -> 200, AuditLog y bump de versión
        $versionAntes = CatalogoCacheVersion::current();
        Sanctum::actingAs($cajero);
        $this->patchJson("/api/v1/catalogo/productos/{$taco->id}/agotado", ['agotado_hoy' => true])
            ->assertOk()
            ->assertJsonPath('data.agotado_hoy', true);

        $this->assertGreaterThan($versionAntes, CatalogoCacheVersion::current());
        $this->assertDatabaseHas('auditoria.audit_logs', [
            'modulo' => 'catalogo',
            'accion' => 'disponibilidad_producto',
            'entidad_id' => (string) $taco->id,
            'estado' => 'ok',
        ]);

        // 3. /catalogo/sync expone agotado_hoy = true
        $syncRes = $this->getJson('/api/v1/catalogo/sync')->assertOk();
        /** @var list<array<string, mixed>> $syncProductos */
        $syncProductos = $syncRes->json('data.productos');
        $tacoSync = collect($syncProductos)->firstWhere('id', $taco->id);
        $this->assertNotNull($tacoSync);
        $this->assertTrue($tacoSync['agotado_hoy']);

        // 4. Landing público excluye producto agotado
        $pubRes = $this->getJson('/api/v1/publico/catalogo')->assertOk();
        /** @var list<array<string, mixed>> $pubProductos */
        $pubProductos = $pubRes->json('data.menus.0.productos');
        $this->assertNull(collect($pubProductos)->firstWhere('id', $taco->id));
        $this->assertNotNull(collect($pubProductos)->firstWhere('id', $consome->id));

        // 5. CrearOrdenAction devuelve 409 PRODUCTO_AGOTADO para producto directo, componente fijo y opción de grupo de combo
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $canal = CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail();

        $this->withHeader('X-Terminal-ID', (string) $terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => (string) Str::uuid(),
                'canal_venta_id' => $canal->id,
                'items' => [['producto_id' => $taco->id, 'cantidad' => 1]],
            ])
            ->assertConflict()
            ->assertJsonPath('error_code', 'PRODUCTO_AGOTADO');

        // Marcar componente fijo de combo agotado con gerente -> combo devuelve 409
        Sanctum::actingAs($gerente);
        $this->patchJson("/api/v1/catalogo/productos/{$consome->id}/agotado", ['agotado_hoy' => true])
            ->assertOk()
            ->assertJsonPath('data.agotado_hoy', true);

        $this->withHeader('X-Terminal-ID', (string) $terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => (string) Str::uuid(),
                'canal_venta_id' => $canal->id,
                'items' => [['producto_id' => $combo->id, 'cantidad' => 1]],
            ])
            ->assertConflict()
            ->assertJsonPath('error_code', 'PRODUCTO_AGOTADO');

        // Opción elegible de grupo de combo agotada -> combo devuelve 409 PRODUCTO_AGOTADO
        $bebidaAgotada = Producto::query()->create([
            'sku' => 'BEB-86-OPT',
            'nombre' => 'Agua Horchata 86',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '30.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
            'agotado_hoy' => true,
        ]);
        $comboGrupo = Producto::query()->create([
            'sku' => 'CMB-86-GRP',
            'nombre' => 'Combo Con Grupo 86',
            'tipo' => TipoProducto::Combo,
            'precio_base_mxn' => '130.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $grupo86 = ComboGrupo::query()->create([
            'combo_producto_id' => $comboGrupo->id,
            'nombre' => 'Bebida',
            'cantidad_requerida' => 1,
            'orden_display' => 1,
        ]);
        $grupo86->opciones()->attach($bebidaAgotada->id, ['precio_extra_mxn' => '0.00', 'activo' => true]);

        $this->withHeader('X-Terminal-ID', (string) $terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => (string) Str::uuid(),
                'canal_venta_id' => $canal->id,
                'items' => [[
                    'producto_id' => $comboGrupo->id,
                    'cantidad' => 1,
                    'opciones_combo' => [[
                        'grupo_id' => $grupo86->id,
                        'producto_id' => $bebidaAgotada->id,
                    ]],
                ]],
            ])
            ->assertConflict()
            ->assertJsonPath('error_code', 'PRODUCTO_AGOTADO');

        // Administrador puede marcar disponible nuevamente
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/catalogo/productos/{$taco->id}/agotado", ['agotado_hoy' => false])
            ->assertOk()
            ->assertJsonPath('data.agotado_hoy', false);

        // 6. Cron pos:resetear-agotados limpia productos restantes y sube versión
        $versionAntesCron = CatalogoCacheVersion::current();
        $this->artisan('pos:resetear-agotados')->assertSuccessful();
        $this->assertFalse((bool) $consome->fresh()?->agotado_hoy);
        $this->assertNull($consome->fresh()?->agotado_en);
        $this->assertGreaterThan($versionAntesCron, CatalogoCacheVersion::current());

        // Segunda ejecución sin agotados no sube versión
        $versionDespuesCron = CatalogoCacheVersion::current();
        $this->artisan('pos:resetear-agotados')->assertSuccessful();
        $this->assertSame($versionDespuesCron, CatalogoCacheVersion::current());

        $this->assertGreaterThanOrEqual(3, AuditLog::query()->where('accion', 'disponibilidad_producto')->count());
    }

    public function test_corte_pre_cierre_bloquea_pedidos_en_horario_normal_y_cruzando_medianoche(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);

        ConfiguracionParametro::query()->where('llave', 'bot.minutos_corte_antes_cierre')->update(['valor' => '20']);
        app(ConfiguracionService::class)->invalidateCache(true);

        [$horarioNormal] = $this->openShift('08:00:00', '16:00:00');
        $cat = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Turno', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horarioNormal->id);

        $taco = Producto::query()->create([
            'sku' => 'TACO-CORTE',
            'nombre' => 'Taco de Birria',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $taco->categorias()->attach($cat->id);
        $menu->productos()->attach($taco->id, ['orden_display' => 1, 'activo' => true]);

        // 15:45 (15 min antes de 16:00, dentro del corte de 20 min) -> bloqueado
        $this->travelTo(CarbonImmutable::create(2026, 5, 10, 15, 45, 0, 'America/Mexico_City'));
        $this->sendWebhookText('5217356667788', 'wamid.corte.1', '2 tacos birria', 'Pedro');

        Http::assertSent(static fn (ClientRequest $req): bool => ($req->data()['type'] ?? '') === 'text'
            && str_contains((string) ($req->data()['text']['body'] ?? ''), 'próximos al cierre'));

        // Horario que cruza medianoche: 20:00 a 02:00 (corte 01:40)
        $horarioNormal->update(['hora_inicio' => '20:00:00', 'hora_fin' => '02:00:00']);

        // 23:30 -> permitido
        $this->travelTo(CarbonImmutable::create(2026, 5, 10, 23, 30, 0, 'America/Mexico_City'));
        $this->sendWebhookText('5217356667799', 'wamid.corte.2', '2 tacos birria', 'Elena');
        Http::assertSent(static fn (ClientRequest $req): bool => ($req->data()['interactive']['type'] ?? '') === 'button'
            && str_contains((string) ($req->data()['interactive']['body']['text'] ?? ''), 'Taco de Birria'));

        // 01:45 -> bloqueado (15 min antes de 02:00)
        $this->travelTo(CarbonImmutable::create(2026, 5, 11, 1, 45, 0, 'America/Mexico_City'));
        $this->sendWebhookText('5217356667700', 'wamid.corte.3', '2 tacos birria', 'Marco');
        Http::assertSent(static fn (ClientRequest $req): bool => ($req->data()['to'] ?? '') === '527356667700'
            && ($req->data()['type'] ?? '') === 'text'
            && str_contains((string) ($req->data()['text']['body'] ?? ''), 'próximos al cierre'));
    }

    public function test_combo_con_todas_las_opciones_agotadas_no_envia_lista_vacia_y_resetea_sesion(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);

        [$horario] = $this->openShift('08:00:00', '16:00:00');
        $cat = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $menu = Menu::query()->create(['nombre' => 'Menú Combo Agotado', 'orden_display' => 1, 'activo' => true]);
        $menu->horarios()->attach($horario->id);

        $taco = Producto::query()->create([
            'sku' => 'TAC-OK',
            'nombre' => 'Taco Disponible',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '35.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $taco->categorias()->attach($cat->id);
        $menu->productos()->attach($taco->id, ['orden_display' => 1, 'activo' => true]);

        $combo = Producto::query()->create([
            'sku' => 'CMB-EMPTY',
            'nombre' => 'Combo Sin Opciones',
            'tipo' => TipoProducto::Combo,
            'precio_base_mxn' => '150.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);
        $combo->categorias()->attach($cat->id);
        $menu->productos()->attach($combo->id, ['orden_display' => 2, 'activo' => true]);

        $grupo = ComboGrupo::query()->create([
            'combo_producto_id' => $combo->id,
            'nombre' => 'Bebida Agotada',
            'cantidad_requerida' => 1,
            'orden_display' => 1,
        ]);
        $bebidaAgotada = Producto::query()->create([
            'sku' => 'BEB-86-ALL',
            'nombre' => 'Refresco Agotado',
            'tipo' => TipoProducto::Simple,
            'precio_base_mxn' => '30.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
            'agotado_hoy' => true,
        ]);
        $grupo->opciones()->attach($bebidaAgotada->id, ['precio_extra_mxn' => '0.00', 'activo' => true]);

        $waId = '5217358889900';
        $this->sendWebhookInteractive($waId, 'wamid.empty.1', 'button_reply', 'btn_ver_menu', 'Elegir por lista', 'Laura');
        $this->sendWebhookInteractive($waId, 'wamid.empty.2', 'list_reply', "cat_{$cat->id}", 'Alimentos', 'Laura');
        $this->sendWebhookInteractive($waId, 'wamid.empty.3', 'list_reply', "prod_{$menu->id}_{$combo->id}", 'Combo Sin Opciones', 'Laura');

        // Nunca debe enviar una lista interactiva con 0 filas
        Http::assertNotSent(static function (ClientRequest $req): bool {
            $data = $req->data();
            if (($data['interactive']['type'] ?? '') !== 'list') {
                return false;
            }
            $rows = $data['interactive']['action']['sections'][0]['rows'] ?? [];

            return $rows === [];
        });

        Http::assertSent(static fn (ClientRequest $req): bool => ($req->data()['type'] ?? '') === 'text'
            && str_contains((string) ($req->data()['text']['body'] ?? ''), 'agotadas por hoy'));

        /** @var WhatsAppSessionRepository $sessions */
        $sessions = app(WhatsAppSessionRepository::class);
        $session = $sessions->load($waId);
        $this->assertSame('categoria', $session['state']);
        $this->assertNull($session['pending_combo']);
    }

    /**
     * @return array{0: Horario, 1: Usuario}
     */
    private function openShift(string $horaInicio, string $horaFin): array
    {
        $horario = Horario::query()->create([
            'nombre' => 'Turno Prueba',
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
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
