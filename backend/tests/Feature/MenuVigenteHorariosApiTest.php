<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Services\ResolverMenuVigenteService;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushOrdenNuevaJob;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Services\WhatsAppConversationService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MenuVigenteHorariosApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $cajero;

    private Terminal $terminal;

    private Horario $horarioFinDeSemana;

    private Horario $horarioEntreSemana;

    private Menu $menuBirria;

    private Menu $menuMolotes;

    /** @var list<array<string, mixed>> */
    private array $mensajesEnviados = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Martes 2026-12-29 10:00 CST (America/Mexico_City)
        $this->travelTo(CarbonImmutable::create(2026, 12, 29, 10, 0, 0, 'America/Mexico_City'));

        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->admin = Usuario::factory()->create(['activo' => true]);
        $this->admin->assignRole('administrador');

        $this->cajero = Usuario::factory()->create(['activo' => true]);
        $this->cajero->assignRole('cajero');

        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();

        $this->horarioFinDeSemana = Horario::query()->where('nombre', 'like', '%Fin de semana%')->firstOrFail();
        $this->horarioEntreSemana = Horario::query()->where('nombre', 'like', '%Martes%')->firstOrFail();
        $this->menuBirria = Menu::query()->where('nombre', 'like', '%Birria%')->firstOrFail();
        $this->menuMolotes = Menu::query()->where('nombre', 'like', '%Molotes%')->firstOrFail();

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.phone_number_id', '109876543210');
        config()->set('whatsapp.access_token', 'EAAG_test_token');
        config()->set('whatsapp.terminal_codigo', 'CAJA-01');
        config()->set('queue.default', 'sync');

        Cache::flush();
        Queue::fake([EnviarPushOrdenNuevaJob::class]);

        $this->mensajesEnviados = [];
        Http::fake([
            'https://graph.facebook.com/*' => function ($request) {
                $this->mensajesEnviados[] = $request->data();

                return Http::response(['messages' => [['id' => 'wamid.test.1']]], 200);
            },
        ]);
    }

    public function test_resolver_menu_vigente_por_dia_y_override_manual_y_expirado(): void
    {
        $resolver = app(ResolverMenuVigenteService::class);

        // Martes 10:00 CST → Molotes
        $martes = CarbonImmutable::create(2026, 12, 29, 10, 0, 0, 'America/Mexico_City');
        $resMartes = $resolver->resolver($martes);
        $this->assertSame('auto', $resMartes['modo']);
        $this->assertSame([$this->menuMolotes->id], $resMartes['menu_ids']);
        $this->assertSame($this->horarioEntreSemana->id, $resMartes['horario_id']);

        // Sábado 10:00 CST → Birria
        $sabado = CarbonImmutable::create(2026, 12, 26, 10, 0, 0, 'America/Mexico_City');
        $resSabado = $resolver->resolver($sabado);
        $this->assertSame('auto', $resSabado['modo']);
        $this->assertSame([$this->menuBirria->id], $resSabado['menu_ids']);
        $this->assertSame($this->horarioFinDeSemana->id, $resSabado['horario_id']);

        // Override manual en martes forzando Birria
        $versionAntes = CatalogoCacheVersion::current();
        $expira = $martes->addHours(2);
        $resolver->establecerOverride($this->menuBirria->id, $expira, $this->admin->id);

        $this->assertGreaterThan($versionAntes, CatalogoCacheVersion::current());
        $resManual = $resolver->resolver($martes);
        $this->assertSame('manual', $resManual['modo']);
        $this->assertSame([$this->menuBirria->id], $resManual['menu_ids']);
        $this->assertNotNull($resManual['override']);

        // Override expirado → se ignora y regresa a regla automática (Molotes)
        $resExpirado = $resolver->resolver($martes->addHours(3));
        $this->assertSame('auto', $resExpirado['modo']);
        $this->assertSame([$this->menuMolotes->id], $resExpirado['menu_ids']);

        // Limpiar override → vuelve a auto
        $resolver->limpiarOverride($this->admin->id);
        $resAuto = $resolver->resolver($martes);
        $this->assertSame('auto', $resAuto['modo']);
        $this->assertSame([$this->menuMolotes->id], $resAuto['menu_ids']);
    }

    public function test_whatsapp_bot_respeta_prioridad_override_luego_horario_turno_luego_reloj(): void
    {
        // Abrir turno en martes con horario de FIN DE SEMANA (Birria)
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $this->horarioFinDeSemana->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => now(),
        ]);

        $service = app(WhatsAppConversationService::class);

        // Sin override: el bot respeta estrictamente el horario_id del turno abierto (Birria)
        $service->handleIncomingMessage('5215512345678', 'wamid.menu.1', 'menu', null, 'Cliente');

        $payloadTurno = json_encode($this->mensajesEnviados);
        $this->assertIsString($payloadTurno);
        $this->assertStringContainsString('Taco de Birria', $payloadTurno);
        $this->assertStringNotContainsString('Molote de Tinga', $payloadTurno);

        // Corregir el turno a Entre Semana (Molotes) vía PATCH /caja/turnos/{turno}/horario
        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/caja/turnos/{$turno->id}/horario", [
            'horario_id' => $this->horarioEntreSemana->id,
        ])->assertOk();

        $this->mensajesEnviados = [];
        $service->handleIncomingMessage('5215512345679', 'wamid.menu.2', 'menu', null, 'Cliente');

        $payloadCorregido = json_encode($this->mensajesEnviados);
        $this->assertIsString($payloadCorregido);
        $this->assertStringContainsString('Molote de Tinga', $payloadCorregido);
        $this->assertStringNotContainsString('Taco de Birria', $payloadCorregido);

        // Override manual a Birria prevalece sobre el horario_id del turno abierto (Molotes)
        $resolver = app(ResolverMenuVigenteService::class);
        $resolver->establecerOverride($this->menuBirria->id, now()->addHours(2), $this->admin->id);

        $this->mensajesEnviados = [];
        $service->handleIncomingMessage('5215512345680', 'wamid.menu.3', 'menu', null, 'Cliente');

        $payloadOverride = json_encode($this->mensajesEnviados);
        $this->assertIsString($payloadOverride);
        $this->assertStringContainsString('Taco de Birria', $payloadOverride);
        $this->assertStringNotContainsString('Molote de Tinga', $payloadOverride);
    }

    public function test_horario_controller_rechaza_overlap_permite_contiguos_y_sincroniza_menu_ids(): void
    {
        Sanctum::actingAs($this->admin);

        // Traslape con Martes a Viernes en martes
        $inicioConf = substr((string) $this->horarioEntreSemana->hora_inicio, 0, 5);
        $finConf = substr((string) $this->horarioEntreSemana->hora_fin, 0, 5);

        $this->postJson('/api/v1/catalogo/horarios', [
            'nombre' => 'Traslapado',
            'hora_inicio' => $inicioConf,
            'hora_fin' => $finConf,
            'dias' => [2],
            'menu_ids' => [$this->menuBirria->id],
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'HORARIO_OVERLAP');

        // Rango contiguo válido (termina exactamente cuando empieza otro o empieza cuando termina otro)
        $this->postJson('/api/v1/catalogo/horarios', [
            'nombre' => 'Tarde Martes',
            'hora_inicio' => $finConf,
            'hora_fin' => '22:00',
            'dias' => [2],
            'menu_ids' => [$this->menuMolotes->id],
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.menu_ids', [$this->menuMolotes->id]);

        // Día distinto (Lunes) mismo rango SÍ es válido
        $this->postJson('/api/v1/catalogo/horarios', [
            'nombre' => 'Lunes Especial',
            'hora_inicio' => $inicioConf,
            'hora_fin' => $finConf,
            'dias' => [1],
            'menu_ids' => [$this->menuBirria->id],
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.menu_ids', [$this->menuBirria->id]);

        // GET /horarios bajo Model::shouldBeStrict() no debe lanzar MissingAttributeException
        // y debe priorizar el horario vigente ahora
        $this->getJson('/api/v1/catalogo/horarios')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->horarioEntreSemana->id)
            ->assertJsonPath('data.0.es_vigente_ahora', true);
    }

    public function test_abrir_turno_rechaza_horario_inactivo(): void
    {
        Sanctum::actingAs($this->cajero);

        $inactivo = Horario::query()->create([
            'nombre' => 'Inactivo',
            'hora_inicio' => '09:00:00',
            'hora_fin' => '13:00:00',
            'activo' => false,
        ]);
        HorarioDia::query()->create(['horario_id' => $inactivo->id, 'dia_semana' => 1]);

        $this->postJson('/api/v1/caja/turnos', [
            'terminal_id' => $this->terminal->id,
            'horario_id' => $inactivo->id,
            'fondo_inicial_mxn' => 500,
        ])->assertStatus(422);
    }

    public function test_patch_corregir_horario_turno_abierto_e_invalidar_cache(): void
    {
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $this->horarioFinDeSemana->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => now(),
        ]);

        // Cajero no tiene catalogo.gestionar → 403
        Sanctum::actingAs($this->cajero);
        $this->patchJson("/api/v1/caja/turnos/{$turno->id}/horario", [
            'horario_id' => $this->horarioEntreSemana->id,
        ])->assertStatus(403);

        // Admin sí puede corregir y queda auditado en auditoria.audit_logs
        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/caja/turnos/{$turno->id}/horario", [
            'horario_id' => $this->horarioEntreSemana->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.horario_id', $this->horarioEntreSemana->id);

        $this->assertDatabaseHas('auditoria.audit_logs', [
            'modulo' => 'pos',
            'accion' => 'turno_horario_corregido',
            'entidad' => 'pos.turnos_caja',
            'entidad_id' => (string) $turno->id,
        ]);

        $versionAntes = CatalogoCacheVersion::current();
        $this->postJson('/api/v1/admin/catalogo/cache/invalidar')
            ->assertOk()
            ->assertJsonPath('data.catalogo_version', $versionAntes + 1)
            ->assertJsonPath('data.menu_vigente_ids', [$this->menuMolotes->id]);
    }

    public function test_alertas_y_catalogo_publico_exponen_version_y_menu_vigente_ids(): void
    {
        Sanctum::actingAs($this->admin);

        $r1 = $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertOk()
            ->assertJsonPath('data.menu_vigente_ids', [$this->menuMolotes->id]);

        $etag1 = $r1->headers->get('ETag');
        $this->assertNotNull($etag1);

        // Al invalidar caché cambia el ETag de alertas
        $this->postJson('/api/v1/admin/catalogo/cache/invalidar')->assertOk();

        $r2 = $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->withHeader('If-None-Match', (string) $etag1)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertOk();

        $this->assertNotSame($etag1, $r2->headers->get('ETag'));

        // Catálogo público expone menu_vigente_ids
        $this->getJson('/api/v1/publico/catalogo')
            ->assertOk()
            ->assertJsonPath('data.menu_vigente_ids', [$this->menuMolotes->id]);
    }
}
