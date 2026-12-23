<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\EnviarPushHandoffWhatsappJob;
use App\Modules\WhatsApp\Models\WhatsappConversacion;
use App\Modules\WhatsApp\Models\WhatsappMensaje;
use App\Modules\WhatsApp\Services\WhatsAppConversationService;
use App\Modules\WhatsApp\Services\WhatsAppHandoffService;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogoBaseSeeder;
use Database\Seeders\ConfiguracionBaseSeeder;
use Database\Seeders\PosBaseSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppTkt040Test extends TestCase
{
    use RefreshDatabase;

    private string $phoneNumberId = '109876543210';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::create(2026, 5, 10, 11, 0, 0, 'America/Mexico_City'));

        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(CatalogoBaseSeeder::class);
        $this->seed(PosBaseSeeder::class);
        $this->seed(ConfiguracionBaseSeeder::class);

        config()->set('whatsapp.enabled', true);
        config()->set('whatsapp.phone_number_id', $this->phoneNumberId);
        config()->set('whatsapp.access_token', 'EAAG_test_token');
        config()->set('whatsapp.app_secret', 'test_secret_040');
        config()->set('whatsapp.terminal_codigo', 'CAJA-01');
        config()->set('queue.default', 'sync');

        Cache::flush();
    }

    public function test_boton_y_keywords_humano_abren_handoff_normal_con_enlace_y_push(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([EnviarPushHandoffWhatsappJob::class]);

        /** @var WhatsAppConversationService $service */
        $service = app(WhatsAppConversationService::class);
        $verBefore = PosAlertVersion::currentHandoff();

        $service->handleIncomingMessage('5217351110001', 'wamid.h1', 'Hablar con persona', 'btn_hablar_humano', 'Ana');

        $conv = WhatsappConversacion::query()->where('wa_id', '527351110001')->first();
        $this->assertNotNull($conv);
        $this->assertSame('abierta_handoff', $conv->estado);
        $this->assertSame('solicitud_cliente', $conv->motivo_handoff);
        $this->assertSame(1, $conv->prioridad);
        $this->assertSame('Ana', $conv->nombre_perfil);
        $this->assertGreaterThan($verBefore, PosAlertVersion::currentHandoff());

        Queue::assertPushedOn('push', EnviarPushHandoffWhatsappJob::class);

        Http::assertSentCount(1);
        Http::assertSent(static function (ClientRequest $req): bool {
            $body = (string) ($req->data()['text']['body'] ?? '');

            return str_contains($body, 'volver al bot')
                && str_contains($body, 'https://wa.me/527351599988');
        });

        $this->assertTrue(AuditLog::query()->where('modulo', 'whatsapp')->where('accion', 'handoff_abierto')->exists());

        // Desactivar enlace directo y probar keyword "asesor"
        ConfiguracionParametro::query()
            ->where('llave', 'bot.handoff_mostrar_enlace_directo')
            ->update(['valor' => 'false']);
        app(ConfiguracionService::class)->invalidateCache();

        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out2']]], 200)]);
        $service->handleIncomingMessage('5217351110002', 'wamid.h2', 'Necesito hablar con un asesor por favor', null, 'Beto');

        $conv2 = WhatsappConversacion::query()->where('wa_id', '527351110002')->first();
        $this->assertNotNull($conv2);
        $this->assertSame('solicitud_cliente', $conv2->motivo_handoff);
        $this->assertSame(1, $conv2->prioridad);

        Http::assertSent(static function (ClientRequest $req): bool {
            if (($req->data()['to'] ?? '') !== '527351110002') {
                return false;
            }
            $body = (string) ($req->data()['text']['body'] ?? '');

            return str_contains($body, 'volver al bot') && ! str_contains($body, 'https://wa.me/');
        });
    }

    public function test_keywords_queja_reclamo_abren_handoff_prioridad_urgente(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([EnviarPushHandoffWhatsappJob::class]);

        /** @var WhatsAppConversationService $service */
        $service = app(WhatsAppConversationService::class);

        $service->handleIncomingMessage('5217351110003', 'wamid.q1', 'Me cobraron doble y quiero una factura o reembolso', null, 'Carla');

        $conv = WhatsappConversacion::query()->where('wa_id', '527351110003')->first();
        $this->assertNotNull($conv);
        $this->assertSame('queja_reclamo', $conv->motivo_handoff);
        $this->assertSame(2, $conv->prioridad);
    }

    public function test_friccion_repetida_ofrece_boton_al_segundo_intento_y_deriva_al_tercero(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([EnviarPushHandoffWhatsappJob::class]);

        $this->openShift('08:00:00', '16:00:00');

        /** @var WhatsAppConversationService $service */
        $service = app(WhatsAppConversationService::class);
        $waId = '5217351110004';

        // 1er fallo -> menú normal
        $service->handleIncomingMessage($waId, 'wamid.f1', 'xyzqwerty1', null, 'Diego');
        $this->assertNull(WhatsappConversacion::query()->where('wa_id', '527351110004')->first());

        // 2do fallo -> ofrece botón btn_hablar_humano con mensaje de fricción
        $service->handleIncomingMessage($waId, 'wamid.f2', 'xyzqwerty2', null, 'Diego');
        $this->assertNull(WhatsappConversacion::query()->where('wa_id', '527351110004')->first());
        Http::assertSent(static function (ClientRequest $req): bool {
            $body = (string) ($req->data()['interactive']['body']['text'] ?? '');
            $buttons = $req->data()['interactive']['action']['buttons'] ?? [];
            $ids = array_map(static fn (array $b): string => (string) ($b['reply']['id'] ?? ''), $buttons);

            return str_contains($body, 'No logré entender tu mensaje')
                && in_array('btn_hablar_humano', $ids, true);
        });

        // 3er fallo -> deriva automáticamente
        $service->handleIncomingMessage($waId, 'wamid.f3', 'xyzqwerty3', null, 'Diego');
        $conv = WhatsappConversacion::query()->where('wa_id', '527351110004')->first();
        $this->assertNotNull($conv);
        $this->assertSame('no_entendido_repetido', $conv->motivo_handoff);
        $this->assertSame(1, $conv->prioridad);
    }

    public function test_silencio_total_del_bot_durante_handoff_y_retorno_con_volver_al_bot(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([EnviarPushHandoffWhatsappJob::class]);

        /** @var WhatsAppConversationService $service */
        $service = app(WhatsAppConversationService::class);
        $waId = '5217351110005';

        // Abrir handoff (envía 1 confirmación)
        $service->handleIncomingMessage($waId, 'wamid.s1', 'quiero hablar con un encargado', null, 'Elena');
        Http::assertSentCount(1);

        // Enviar 2 mensajes más mientras handoff está activo: el bot debe guardar silencio absoluto
        $service->handleIncomingMessage($waId, 'wamid.s2', 'Hola? Sigo esperando', null, 'Elena');
        $service->handleIncomingMessage($waId, 'wamid.s3', 'horarios', null, 'Elena');
        Http::assertSentCount(1);

        $conv = WhatsappConversacion::query()->where('wa_id', '527351110005')->firstOrFail();
        $this->assertSame(3, WhatsappMensaje::query()
            ->where('conversacion_id', $conv->id)
            ->where('direccion', 'entrante')
            ->count());

        // Cliente escribe "volver al bot" -> se resuelve el handoff y el bot responde menú/bienvenida
        $service->handleIncomingMessage($waId, 'wamid.s4', 'Volver al bot', null, 'Elena');
        $conv->refresh();
        $this->assertSame('resuelta', $conv->estado);
        $this->assertNotNull($conv->resuelto_en);
        Http::assertSentCount(2);
    }

    public function test_alertas_ordenes_incluyen_handoffs_con_turno_cerrado_y_abierto_y_etag_dinamico(): void
    {
        Queue::fake([EnviarPushHandoffWhatsappJob::class]);
        $cajero = $this->createUserWithRole('cajero');
        Sanctum::actingAs($cajero);

        // Sin turno abierto todavía
        $res0 = $this->getJson('/api/v1/pos/ordenes/alertas');
        $res0->assertOk()
            ->assertJsonPath('data.turno_caja_id', null)
            ->assertJsonPath('data.handoffs_pendientes', 0)
            ->assertJsonPath('data.handoffs_urgentes', 0)
            ->assertJsonPath('data.ultimo_handoff_mensaje_id', 0);

        $etag0 = (string) $res0->headers->get('ETag');
        $this->assertStringContainsString('wa-none-h', $etag0);

        // 304 con ETag vigente
        $this->withHeader('If-None-Match', $etag0)
            ->getJson('/api/v1/pos/ordenes/alertas')
            ->assertStatus(304);

        // Abrir un handoff urgente fuera de turno
        /** @var WhatsAppHandoffService $handoff */
        $handoff = app(WhatsAppHandoffService::class);
        $handoff->openOrReuseHandoff('5217351110006', 'Felipe', 'queja_reclamo', 'Tengo una queja', 'wamid.al1');

        // ETag viejo ya no retorna 304, ahora reporta el handoff urgente aun con turno cerrado
        $res1 = $this->withHeader('If-None-Match', $etag0)
            ->getJson('/api/v1/pos/ordenes/alertas');
        $res1->assertOk()
            ->assertJsonPath('data.turno_caja_id', null)
            ->assertJsonPath('data.handoffs_pendientes', 1)
            ->assertJsonPath('data.handoffs_urgentes', 1);
        $this->assertGreaterThan(0, (int) $res1->json('data.ultimo_handoff_mensaje_id'));
        $this->assertNotSame($etag0, (string) $res1->headers->get('ETag'));

        // Abrir turno y confirmar que también incluye campos de handoff y h{ver} en ETag
        $this->openShift('08:00:00', '16:00:00');
        $res2 = $this->getJson('/api/v1/pos/ordenes/alertas');
        $res2->assertOk()
            ->assertJsonPath('data.handoffs_pendientes', 1)
            ->assertJsonPath('data.handoffs_urgentes', 1);
        $this->assertNotNull($res2->json('data.turno_caja_id'));
        $this->assertStringContainsString('-h', (string) $res2->headers->get('ETag'));
    }

    public function test_endpoints_rest_handoff_ciclo_completo_ventana_24h_y_permisos(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([EnviarPushHandoffWhatsappJob::class]);

        /** @var WhatsAppHandoffService $handoff */
        $handoff = app(WhatsAppHandoffService::class);
        $opened = $handoff->openOrReuseHandoff('5217351110007', 'Gaby', 'queja_reclamo', 'Mi pedido llegó frío', 'wamid.r1');
        $conv = $opened['conversacion'];

        // Usuario sin permiso -> 403
        $sinPermiso = Usuario::withoutAuditing(static fn (): Usuario => Usuario::query()->create([
            'nombre' => 'Invitado',
            'email' => 'invitado-tkt040@test.local',
            'password_hash' => bcrypt('secret123'),
            'activo' => true,
        ]));
        Sanctum::actingAs($sinPermiso);
        $this->getJson('/api/v1/whatsapp/conversaciones')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'PERMISO_DENEGADO');

        // Cajero con permiso whatsapp.handoff.atender
        $cajero = $this->createUserWithRole('cajero');
        Sanctum::actingAs($cajero);

        // Listar activas
        $this->getJson('/api/v1/whatsapp/conversaciones?estado=activas')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $conv->id)
            ->assertJsonPath('data.0.prioridad', 2)
            ->assertJsonPath('data.0.ventana_24h_activa', true);

        // Obtener mensajes
        $this->getJson("/api/v1/whatsapp/conversaciones/{$conv->id}/mensajes")
            ->assertOk()
            ->assertJsonPath('data.conversacion.id', $conv->id)
            ->assertJsonCount(1, 'data.mensajes');

        // Tomar chat
        $this->postJson("/api/v1/whatsapp/conversaciones/{$conv->id}/tomar")
            ->assertOk()
            ->assertJsonPath('data.estado', 'en_atencion')
            ->assertJsonPath('data.asignado_a.id', $cajero->id);

        // Enviar respuesta humana dentro de ventana 24h (límite exacto 23h59m)
        $conv->ultimo_mensaje_entrante_en = now()->subHours(23)->subMinutes(59);
        $conv->save();

        $this->postJson("/api/v1/whatsapp/conversaciones/{$conv->id}/mensajes", [
            'contenido' => 'Hola Gaby, te reponemos tu pedido de inmediato.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.direccion', 'saliente_humano')
            ->assertJsonPath('data.usuario.id', $cajero->id);

        // Simular expiración de ventana 24h (límite exacto 24h01m) -> 409 VENTANA_24H_EXPIRADA con details.wa_me_url
        $conv->ultimo_mensaje_entrante_en = now()->subHours(24)->subMinute();
        $conv->save();

        $this->postJson("/api/v1/whatsapp/conversaciones/{$conv->id}/mensajes", [
            'contenido' => 'Mensaje tardío',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'VENTANA_24H_EXPIRADA')
            ->assertJsonPath('details.wa_me_url', 'https://wa.me/527351110007');

        // Resolver conversación
        $this->postJson("/api/v1/whatsapp/conversaciones/{$conv->id}/resolver", [
            'notificar_cliente' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.estado', 'resuelta');

        // Aparece en estado=resueltas y ya no en activas
        $this->getJson('/api/v1/whatsapp/conversaciones?estado=activas')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/whatsapp/conversaciones?estado=resueltas')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $conv->id);

        // Verificar pistas de auditoría
        $this->assertTrue(AuditLog::query()->where('modulo', 'whatsapp')->where('accion', 'handoff_tomado')->exists());
        $this->assertTrue(AuditLog::query()->where('modulo', 'whatsapp')->where('accion', 'handoff_mensaje_enviado')->exists());
        $this->assertTrue(AuditLog::query()->where('modulo', 'whatsapp')->where('accion', 'handoff_resuelto')->exists());
    }

    public function test_cron_cierra_handoffs_expirados_y_respeta_activos(): void
    {
        Queue::fake([EnviarPushHandoffWhatsappJob::class]);

        /** @var WhatsAppHandoffService $handoff */
        $handoff = app(WhatsAppHandoffService::class);
        $expirada = $handoff->openOrReuseHandoff('5217351110008', 'Hugo', 'solicitud_cliente', 'Ayuda', 'wamid.c1')['conversacion'];
        $reciente = $handoff->openOrReuseHandoff('5217351110009', 'Inés', 'solicitud_cliente', 'Ayuda 2', 'wamid.c2')['conversacion'];

        DB::table('pos.whatsapp_conversaciones')
            ->where('id', $expirada->id)
            ->update(['ultimo_mensaje_entrante_en' => now()->subMinutes(45)->toIso8601String()]);

        // Conversación con mensaje entrante viejo (>30 min) pero respuesta humana reciente NO debe cerrarse
        $conRespuestaReciente = $handoff->openOrReuseHandoff('5217351110012', 'Julio', 'solicitud_cliente', 'Ayuda 3', 'wamid.c3')['conversacion'];
        $conRespuestaReciente->ultimo_mensaje_entrante_en = now()->subMinutes(45);
        $conRespuestaReciente->save();
        $cajero = $this->createUserWithRole('cajero');
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        $handoff->sendHumanReply($conRespuestaReciente, $cajero, 'Ya te estoy revisando.');

        $verBefore = PosAlertVersion::currentHandoff();

        $this->artisan('pos:cerrar-handoffs-expirados')->assertSuccessful();

        $expirada->refresh();
        $reciente->refresh();
        $conRespuestaReciente->refresh();

        $this->assertSame('resuelta', $expirada->estado);
        $this->assertNotNull($expirada->resuelto_en);
        $this->assertSame('abierta_handoff', $reciente->estado);
        $this->assertSame('en_atencion', $conRespuestaReciente->estado);
        $this->assertGreaterThan($verBefore, PosAlertVersion::currentHandoff());
    }

    public function test_handoff_registra_media_ubicacion_e_idempotencia_sin_duplicar(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]], 200)]);
        Queue::fake([EnviarPushHandoffWhatsappJob::class]);

        /** @var WhatsAppConversationService $service */
        $service = app(WhatsAppConversationService::class);
        /** @var WhatsAppHandoffService $handoff */
        $handoff = app(WhatsAppHandoffService::class);

        $waId = '5217351110013';
        $service->handleIncomingMessage($waId, 'wamid.m1', 'quiero hablar con una persona', null, 'Karen');
        Http::assertSentCount(1);

        // Media y ubicación durante handoff: bot silenciado, guardados con tipo correcto
        $service->handleIncomingMessage($waId, 'wamid.m2', 'Foto del ticket', null, 'Karen', null, ['id' => 'media_1', 'mime_type' => 'image/jpeg']);
        $service->handleIncomingMessage($waId, 'wamid.m3', '', null, 'Karen', ['latitude' => 18.812345, 'longitude' => -98.951234, 'name' => 'Casa']);
        Http::assertSentCount(1);

        $conv = WhatsappConversacion::query()->where('wa_id', '527351110013')->firstOrFail();
        $this->assertTrue(WhatsappMensaje::query()->where('conversacion_id', $conv->id)->where('tipo', 'media')->exists());
        $this->assertTrue(WhatsappMensaje::query()->where('conversacion_id', $conv->id)->where('tipo', 'location')->exists());

        // Re-invocar openOrReuseHandoff con motivo urgente escala prioridad a 2 y deduplica wamid
        $reused = $handoff->openOrReuseHandoff($waId, 'Karen', 'queja_reclamo', 'Foto del ticket', 'wamid.m2');
        $this->assertFalse($reused['created']);
        $this->assertSame($conv->id, $reused['conversacion']->id);
        $this->assertSame(2, $reused['conversacion']->prioridad);
        $this->assertSame(1, WhatsappMensaje::query()->where('wamid', 'wamid.m2')->count());
    }

    public function test_invariantes_5fn_indice_unico_parcial_y_check_motivo(): void
    {
        WhatsappConversacion::query()->create([
            'wa_id' => '527351110010',
            'estado' => 'abierta_handoff',
            'motivo_handoff' => 'solicitud_cliente',
            'prioridad' => 1,
        ]);

        // No debe permitir segunda conversación activa para el mismo wa_id
        $duplicadoFallo = false;
        try {
            WhatsappConversacion::query()->create([
                'wa_id' => '527351110010',
                'estado' => 'en_atencion',
                'motivo_handoff' => 'manual',
                'prioridad' => 1,
            ]);
        } catch (QueryException) {
            $duplicadoFallo = true;
        }
        $this->assertTrue($duplicadoFallo, 'El índice único parcial ux_pos_wa_conv_activa_wa_id debe impedir dos conversaciones activas.');

        // Motivo descartado ("alergeno") debe ser rechazado por CHECK constraint
        $motivoInvalidoFallo = false;
        try {
            WhatsappConversacion::query()->create([
                'wa_id' => '527351110011',
                'estado' => 'abierta_handoff',
                'motivo_handoff' => 'alergeno',
                'prioridad' => 2,
            ]);
        } catch (QueryException) {
            $motivoInvalidoFallo = true;
        }
        $this->assertTrue($motivoInvalidoFallo, 'El CHECK chk_pos_wa_conv_motivo debe rechazar motivos no permitidos.');
    }

    private function createUserWithRole(string $role): Usuario
    {
        $user = Usuario::withoutAuditing(static fn (): Usuario => Usuario::query()->create([
            'nombre' => ucfirst($role).' TKT040',
            'email' => "{$role}-".uniqid('', true).'@test.local',
            'password_hash' => bcrypt('secret123'),
            'activo' => true,
        ]));
        $user->assignRole($role);

        return $user;
    }

    /**
     * @return array{0: Horario, 1: TurnoCaja}
     */
    private function openShift(string $horaInicio, string $horaFin): array
    {
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $cajero = $this->createUserWithRole('cajero');

        $horario = Horario::query()->create([
            'nombre' => 'Turno Prueba',
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'activo' => true,
        ]);

        $turno = TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $cajero->id,
            'horario_id' => $horario->id,
            'estado' => EstadoTurnoCaja::Abierto,
            'fondo_inicial_mxn' => '500.00',
            'abierto_en' => now(),
        ]);

        return [$horario, $turno];
    }
}
