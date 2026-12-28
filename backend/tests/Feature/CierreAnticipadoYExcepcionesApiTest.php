<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioExcepcion;
use App\Modules\Catalogo\Services\ServicioEstadoService;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushOrdenNuevaJob;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Models\TurnoCierreAnticipado;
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

class CierreAnticipadoYExcepcionesApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $cajero;

    private Terminal $terminal;

    private Horario $horario;

    /** @var list<array<string, mixed>> */
    private array $mensajesEnviados = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 11, 0, 0, 'America/Mexico_City'));

        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->admin = Usuario::factory()->create(['activo' => true]);
        $this->admin->assignRole('administrador');

        $this->cajero = Usuario::factory()->create(['activo' => true]);
        $this->cajero->assignRole('cajero');

        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $this->horario = Horario::query()->firstOrFail();

        ConfiguracionParametro::query()
            ->where('llave', 'bot.minutos_corte_antes_cierre')
            ->update(['valor' => '20']);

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

                return Http::response(['messages' => [['id' => 'wamid.test']]], 200);
            },
        ]);
    }

    public function test_cierre_anticipado_con_mensaje_generico_y_reapertura_posterior(): void
    {
        Sanctum::actingAs($this->cajero);

        $turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => now()->subHours(2),
        ]);

        $res = $this->postJson("/api/v1/caja/turnos/{$turno->id}/cierre", [
            'efectivo_contado_cierre_mxn' => '500.00',
            'cierre_anticipado' => true,
            'motivo_cierre_anticipado' => 'sin_producto',
        ]);

        $res->assertOk()
            ->assertJsonPath('data.cierre_anticipado.motivo', 'sin_producto')
            ->assertJsonPath('data.cierre_anticipado.mensaje_publico', ServicioEstadoService::MENSAJE_CIERRE_GENERICO);

        $this->assertDatabaseHas('pos.turno_cierres_anticipados', [
            'turno_caja_id' => $turno->id,
            'fecha_operativa' => '2026-06-15',
            'motivo' => 'sin_producto',
            'mensaje_publico' => ServicioEstadoService::MENSAJE_CIERRE_GENERICO,
        ]);

        $this->assertDatabaseHas('auditoria.audit_logs', [
            'modulo' => 'pos',
            'accion' => 'cierre_anticipado_turno',
            'entidad_id' => (string) $turno->id,
        ]);

        $estado = app(ServicioEstadoService::class)->estadoHoy();
        $this->assertSame('cierre_anticipado', $estado['tipo']);
        $this->assertFalse($estado['acepta_pedidos']);

        // Reabrir un turno posterior en la misma fecha operativa levanta el cierre anticipado
        $this->travel(5)->minutes();
        $reapertura = $this->postJson('/api/v1/caja/turnos', [
            'terminal_id' => $this->terminal->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '300.00',
        ]);
        $reapertura->assertCreated();

        $estadoTrasReapertura = app(ServicioEstadoService::class)->estadoHoy();
        $this->assertSame('normal', $estadoTrasReapertura['tipo']);
        $this->assertTrue($estadoTrasReapertura['acepta_pedidos']);
    }

    public function test_cierre_anticipado_personalizado_y_estado_servicio_fuera_de_cache_en_publico(): void
    {
        // Precalentar caché de catálogo público con estado normal
        $publicoAntes = $this->getJson('/api/v1/publico/catalogo');
        $publicoAntes->assertOk()
            ->assertJsonPath('data.estado_servicio.tipo', 'normal')
            ->assertJsonPath('data.estado_servicio.acepta_pedidos', true);

        Sanctum::actingAs($this->cajero);
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => now()->subHour(),
        ]);

        $mensajeCustom = 'Hoy cerramos temprano por evento privado, ¡nos vemos mañana!';
        $this->postJson("/api/v1/caja/turnos/{$turno->id}/cierre", [
            'efectivo_contado_cierre_mxn' => '500.00',
            'cierre_anticipado' => true,
            'motivo_cierre_anticipado' => 'cierre_temprano',
            'mensaje_publico' => $mensajeCustom,
        ])->assertOk();

        // El endpoint público refleja el cierre anticipado al instante fuera de caché
        $publicoDespues = $this->getJson('/api/v1/publico/catalogo');
        $publicoDespues->assertOk()
            ->assertJsonPath('data.estado_servicio.tipo', 'cierre_anticipado')
            ->assertJsonPath('data.estado_servicio.acepta_pedidos', false)
            ->assertJsonPath('data.estado_servicio.mensaje_publico', $mensajeCustom);
    }

    public function test_crud_horario_excepciones_y_validacion_fecha_unica(): void
    {
        // Cajero no tiene permiso catalogo.gestionar
        Sanctum::actingAs($this->cajero);
        $this->getJson('/api/v1/catalogo/horarios/excepciones')->assertStatus(403);

        Sanctum::actingAs($this->admin);

        // Crear día cerrado
        $cerrado = $this->postJson('/api/v1/catalogo/horarios/excepciones', [
            'fecha' => '2026-06-20',
            'tipo' => 'cerrado',
            'motivo_interno' => 'Fumigación',
            'mensaje_publico' => 'Cerrado por mantenimiento.',
        ]);
        $cerrado->assertCreated()
            ->assertJsonPath('data.tipo', 'cerrado')
            ->assertJsonPath('data.hora_inicio', null);

        // Fecha duplicada falla con 422
        $duplicado = $this->postJson('/api/v1/catalogo/horarios/excepciones', [
            'fecha' => '2026-06-20',
            'tipo' => 'horario_especial',
            'hora_inicio' => '10:00',
            'hora_fin' => '14:00',
        ]);
        $duplicado->assertStatus(422);

        // Actualizar a horario especial
        $id = (int) $cerrado->json('data.id');
        $actualizado = $this->patchJson("/api/v1/catalogo/horarios/excepciones/{$id}", [
            'tipo' => 'horario_especial',
            'hora_inicio' => '09:00',
            'hora_fin' => '13:30',
            'mensaje_publico' => 'Horario especial de mantenimiento.',
        ]);
        $actualizado->assertOk()
            ->assertJsonPath('data.tipo', 'horario_especial')
            ->assertJsonPath('data.hora_inicio', '09:00')
            ->assertJsonPath('data.hora_fin', '13:30');

        // Listar
        $this->getJson('/api/v1/catalogo/horarios/excepciones')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Eliminar (soft-delete) permite volver a crear en la misma fecha
        $this->deleteJson("/api/v1/catalogo/horarios/excepciones/{$id}")->assertNoContent();

        $recreado = $this->postJson('/api/v1/catalogo/horarios/excepciones', [
            'fecha' => '2026-06-20',
            'tipo' => 'cerrado',
        ]);
        $recreado->assertCreated();
    }

    public function test_abrir_turno_en_dia_marcado_cerrado_requiere_forzar(): void
    {
        HorarioExcepcion::query()->create([
            'fecha' => '2026-06-15',
            'tipo' => 'cerrado',
            'motivo_interno' => 'Descanso obligatorio',
            'activo' => true,
        ]);

        Sanctum::actingAs($this->cajero);

        $this->postJson('/api/v1/caja/turnos', [
            'terminal_id' => $this->terminal->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '500.00',
        ])->assertStatus(409);

        $this->postJson('/api/v1/caja/turnos', [
            'terminal_id' => $this->terminal->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '500.00',
            'forzar_dia_cerrado' => true,
        ])->assertCreated();
    }

    public function test_whatsapp_precedencia_cierre_anticipado_cerrado_y_horario_especial(): void
    {
        $bot = app(WhatsAppConversationService::class);
        $wa = '5217351119999';

        $turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => now()->subHour(),
        ]);

        // 1) Horario especial: 10:00 a 12:00 (corte 20 min antes -> 11:40)
        $excepcion = HorarioExcepcion::query()->create([
            'fecha' => '2026-06-15',
            'tipo' => 'horario_especial',
            'hora_inicio' => '10:00:00',
            'hora_fin' => '12:00:00',
            'mensaje_publico' => 'Hoy cerramos a las 12:00.',
            'activo' => true,
        ]);

        // A las 11:00 está dentro de ventana -> envía menú de bienvenida normal
        $bot->handleIncomingMessage($wa, 'wamid.1', 'hola', null, 'Cliente Test');
        $ultimo = end($this->mensajesEnviados);
        $this->assertNotFalse($ultimo);
        $this->assertSame('interactive', $ultimo['type'] ?? null);
        $body = (string) ($ultimo['interactive']['body']['text'] ?? '');
        $this->assertStringContainsString('Elegir por lista', json_encode($ultimo['interactive']['action']['buttons'] ?? []));
        $this->assertNotEmpty($body);

        // A las 11:45 ya pasó el corte (11:40) -> rechaza con aviso de horario especial
        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 11, 45, 0, 'America/Mexico_City'));
        $bot->handleIncomingMessage($wa, 'wamid.2', 'hola', null, 'Cliente Test');
        $ultimoCorte = end($this->mensajesEnviados);
        $this->assertNotFalse($ultimoCorte);
        $textoCorte = (string) ($ultimoCorte['interactive']['body']['text'] ?? '');
        $this->assertStringContainsString('horario especial', $textoCorte);

        // 2) Día cerrado -> rechaza con mensaje_publico exacto
        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 11, 0, 0, 'America/Mexico_City'));
        $excepcion->update([
            'tipo' => 'cerrado',
            'hora_inicio' => null,
            'hora_fin' => null,
            'mensaje_publico' => 'Hoy no abrimos por festivo.',
        ]);
        $bot->handleIncomingMessage($wa, 'wamid.3', 'horarios', null, 'Cliente Test');
        $ultimoHorarios = end($this->mensajesEnviados);
        $this->assertNotFalse($ultimoHorarios);
        $this->assertStringContainsString('Hoy no abrimos por festivo.', (string) ($ultimoHorarios['text']['body'] ?? ''));

        $bot->handleIncomingMessage($wa, 'wamid.4', 'hola', null, 'Cliente Test');
        $ultimoCerrado = end($this->mensajesEnviados);
        $this->assertNotFalse($ultimoCerrado);
        $this->assertStringContainsString('Hoy no abrimos por festivo.', (string) ($ultimoCerrado['interactive']['body']['text'] ?? ''));

        // 3) Cierre anticipado tiene máxima precedencia
        $turno->update(['estado' => EstadoTurnoCaja::Cerrado, 'cerrado_en' => now()]);
        TurnoCierreAnticipado::query()->create([
            'turno_caja_id' => $turno->id,
            'fecha_operativa' => '2026-06-15',
            'motivo' => 'sin_producto',
            'mensaje_publico' => '¡Se acabó la birria por hoy!',
            'creado_por_id' => $this->cajero->id,
            'creado_en' => now(),
        ]);

        $bot->handleIncomingMessage($wa, 'wamid.5', 'hola', null, 'Cliente Test');
        $ultimoAnticipado = end($this->mensajesEnviados);
        $this->assertNotFalse($ultimoAnticipado);
        $this->assertStringContainsString('¡Se acabó la birria por hoy!', (string) ($ultimoAnticipado['interactive']['body']['text'] ?? ''));
    }

    public function test_horario_especial_con_cruce_de_medianoche(): void
    {
        $bot = app(WhatsAppConversationService::class);
        $wa = '5217352228888';

        TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => now()->subHour(),
        ]);

        HorarioExcepcion::query()->create([
            'fecha' => '2026-06-15',
            'tipo' => 'horario_especial',
            'hora_inicio' => '20:00:00',
            'hora_fin' => '01:00:00',
            'activo' => true,
        ]);

        HorarioExcepcion::query()->create([
            'fecha' => '2026-06-16',
            'tipo' => 'horario_especial',
            'hora_inicio' => '20:00:00',
            'hora_fin' => '01:00:00',
            'activo' => true,
        ]);

        // 23:30 dentro de 20:00 - 01:00 (corte 00:40) -> acepta pedidos
        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 23, 30, 0, 'America/Mexico_City'));
        $bot->handleIncomingMessage($wa, 'wamid.m1', 'hola', null, 'Cliente Medianoche');
        $enVentana = end($this->mensajesEnviados);
        $this->assertNotFalse($enVentana);
        $this->assertStringContainsString('Elegir por lista', json_encode($enVentana['interactive']['action']['buttons'] ?? []));

        // 00:45 ya pasó el corte (00:40) -> rechaza con aviso de horario especial
        $this->travelTo(CarbonImmutable::create(2026, 6, 16, 0, 45, 0, 'America/Mexico_City'));
        $bot->handleIncomingMessage($wa, 'wamid.m2', 'hola', null, 'Cliente Medianoche');
        $enCorte = end($this->mensajesEnviados);
        $this->assertNotFalse($enCorte);
        $this->assertStringContainsString('horario especial', (string) ($enCorte['interactive']['body']['text'] ?? ''));
    }
}
