<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\Sistema\Jobs\EnviarAlertaFalloCriticoJob;
use App\Modules\Sistema\Mail\AlertaFalloCriticoMailable;
use App\Modules\Sistema\Services\CriticalErrorReporter;
use App\Support\Exceptions\DomainProblemException;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class CriticalErrorReporterTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $adminActivo;

    private Usuario $adminInactivo;

    private Usuario $gerente;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(DatabaseSeeder::class);

        $this->adminActivo = Usuario::factory()->create([
            'nombre' => 'Admin Principal',
            'email' => 'admin.principal@birriaelmuneco.com',
            'activo' => true,
        ]);
        $this->adminActivo->assignRole('administrador');

        $this->adminInactivo = Usuario::factory()->create([
            'nombre' => 'Admin Inactivo',
            'email' => 'admin.inactivo@birriaelmuneco.com',
            'activo' => false,
        ]);
        $this->adminInactivo->assignRole('administrador');

        $this->gerente = Usuario::factory()->create([
            'nombre' => 'Gerente Turno',
            'email' => 'gerente@birriaelmuneco.com',
            'activo' => true,
        ]);
        $this->gerente->assignRole('gerente');
    }

    public function test_captura_excepcion_critica_y_envia_a_admins_activos_y_correos_extra_saneados(): void
    {
        Queue::fake();

        ConfiguracionParametro::query()
            ->where('llave', 'notificaciones.alertas_correos_extra')
            ->update(['valor' => 'soporte@ejemplo.com, correo-invalido, ADMIN.PRINCIPAL@birriaelmuneco.com']);
        app(ConfiguracionService::class)->invalidateCache();

        $reporter = app(CriticalErrorReporter::class);
        $dispatched = $reporter->report(new RuntimeException('Fallo crítico de prueba en BD'));

        $this->assertTrue($dispatched);

        Queue::assertPushed(EnviarAlertaFalloCriticoJob::class, function (EnviarAlertaFalloCriticoJob $job): bool {
            return $job->destinatarios === [
                'admin.principal@birriaelmuneco.com',
                'soporte@ejemplo.com',
            ]
                && $job->payload->origen === 'backend'
                && $job->payload->clase === RuntimeException::class
                && str_contains($job->payload->mensaje, 'Fallo crítico de prueba en BD');
        });

        $this->assertDatabaseHas('auditoria.audit_logs', [
            'modulo' => 'sistema',
            'accion' => 'alerta_fallo_critico',
            'paso' => 'encolada',
            'estado' => EstadoAuditLog::Error->value,
        ]);
    }

    public function test_ignora_excepciones_4xx_validacion_auth_throttle_y_mailer(): void
    {
        Queue::fake();
        $reporter = app(CriticalErrorReporter::class);

        $ignored = [
            ValidationException::withMessages(['campo' => ['Requerido']]),
            new AuthenticationException('No autenticado'),
            new AuthorizationException('Prohibido'),
            new ModelNotFoundException('No encontrado'),
            new ThrottleRequestsException('Demasiadas peticiones'),
            new DomainProblemException(422, 'REGLA_NEGOCIO', 'Error de negocio 422'),
            new NotFoundHttpException('Ruta no encontrada'),
            new TransportException('SMTP caído'),
            new RuntimeException('Envuelto desde mailer', 0, new TransportException('SMTP timeout')),
        ];

        foreach ($ignored as $ex) {
            $this->assertFalse($reporter->report($ex), 'Debió ignorar '.$ex::class);
        }

        Queue::assertNotPushed(EnviarAlertaFalloCriticoJob::class);

        // DomainProblemException 500+ SÍ debe reportarse
        $this->assertTrue($reporter->report(new DomainProblemException(503, 'SERVICIO_CAIDO', 'Caída crítica')));
        Queue::assertPushed(EnviarAlertaFalloCriticoJob::class, 1);
    }

    public function test_deduplica_por_huella_y_aplica_tope_de_rafaga_3_en_10_min(): void
    {
        Queue::fake();
        $reporter = app(CriticalErrorReporter::class);

        // Misma clase/archivo/línea -> solo se reporta una vez
        $makeSameLine = static fn (): RuntimeException => new RuntimeException('Error repetido');
        $this->assertTrue($reporter->report($makeSameLine()));
        $this->assertFalse($reporter->report($makeSameLine()));

        // Otros 2 errores en líneas distintas completan el tope de 3 en 10 min
        $this->assertTrue($reporter->report(new RuntimeException('Error 2')));
        $this->assertTrue($reporter->report(new RuntimeException('Error 3')));

        // 4to error distinto dentro de la ventana de 10 min -> bloqueado por ráfaga
        $this->assertFalse($reporter->report(new RuntimeException('Error 4 bloqueado')));

        Queue::assertPushed(EnviarAlertaFalloCriticoJob::class, 3);
    }

    public function test_no_filtra_tokens_passwords_ni_pins_en_payload_ni_mailable(): void
    {
        Mail::fake();
        $reporter = app(CriticalErrorReporter::class);

        $ex = new RuntimeException(
            'Fallo con Authorization: Bearer 42|SuperSecretSanctumToken987654 '
            .'password=MiPasswordSuperSecreta pin=9876 '
            .'json={"password": "JsonPassword123", "pin": "4321", "token": "99|JsonSanctumTok"} '
            .'quoted=ok password="QuotedSecret" pin=\'7788\''
        );
        $dispatched = $reporter->report($ex, [
            'password' => 'no-debe-salir',
            'pin_hash' => 'hash-secreto',
            'authorization' => 'Bearer otro-token',
            'componente_seguro' => 'caja-pos',
        ]);

        $this->assertTrue($dispatched);

        Mail::assertSent(AlertaFalloCriticoMailable::class, function (AlertaFalloCriticoMailable $mail): bool {
            $html = $mail->render();

            return ! str_contains($html, 'SuperSecretSanctumToken987654')
                && ! str_contains($html, 'MiPasswordSuperSecreta')
                && ! str_contains($html, '9876')
                && ! str_contains($html, 'JsonPassword123')
                && ! str_contains($html, '4321')
                && ! str_contains($html, 'JsonSanctumTok')
                && ! str_contains($html, 'QuotedSecret')
                && ! str_contains($html, '7788')
                && ! str_contains($html, 'no-debe-salir')
                && ! str_contains($html, 'hash-secreto')
                && str_contains($html, '[REDACTED]')
                && str_contains($html, 'caja-pos')
                && str_contains($html, $mail->payload->correlationId);
        });
    }

    public function test_queue_failing_reporta_job_normal_y_excluye_alerta_job(): void
    {
        Queue::fake();

        $normalJob = new class
        {
            public function resolveName(): string
            {
                return 'App\\Modules\\WhatsApp\\Jobs\\ProcesarMensajeWhatsAppJob';
            }

            public function getQueue(): string
            {
                return 'whatsapp';
            }

            public function uuid(): string
            {
                return 'uuid-job-1';
            }
        };

        event(new JobFailed('redis', $normalJob, new RuntimeException('Fallo en job WhatsApp')));

        Queue::assertPushed(EnviarAlertaFalloCriticoJob::class, function (EnviarAlertaFalloCriticoJob $job): bool {
            return $job->payload->origen === 'queue_job'
                && $job->payload->rutaOMetodo === 'JOB App\\Modules\\WhatsApp\\Jobs\\ProcesarMensajeWhatsAppJob';
        });

        // Ahora simular fallo del propio EnviarAlertaFalloCriticoJob -> NO debe volver a encolarse
        $alertaJob = new class
        {
            public function resolveName(): string
            {
                return EnviarAlertaFalloCriticoJob::class;
            }

            public function getQueue(): string
            {
                return 'default';
            }

            public function uuid(): string
            {
                return 'uuid-job-alerta';
            }
        };

        event(new JobFailed('redis', $alertaJob, new RuntimeException('Fallo interno de alerta')));

        Queue::assertPushed(EnviarAlertaFalloCriticoJob::class, 1);
    }

    public function test_respeta_interruptor_alertas_criticas_activas_en_false(): void
    {
        Queue::fake();

        ConfiguracionParametro::query()
            ->where('llave', 'notificaciones.alertas_criticas_activas')
            ->update(['valor' => 'false']);
        app(ConfiguracionService::class)->invalidateCache();

        $reporter = app(CriticalErrorReporter::class);
        $this->assertFalse($reporter->report(new RuntimeException('No debe enviarse')));
        Queue::assertNotPushed(EnviarAlertaFalloCriticoJob::class);
    }

    public function test_endpoint_errores_criticos_frontend_reporta_y_audita(): void
    {
        Queue::fake();

        $this->actingAs($this->gerente, 'sanctum')
            ->postJson('/api/v1/sistema/errores-criticos', [
                'mensaje' => 'TypeError: Cannot read properties of undefined',
                'ruta' => '/admin/reportes',
                'componente' => 'ReportesPanel',
                'stack' => "at ReportesPanel.vue:42\nat callWithErrorHandling",
            ])
            ->assertStatus(202)
            ->assertJsonPath('data.reportado', true);

        Queue::assertPushed(EnviarAlertaFalloCriticoJob::class, function (EnviarAlertaFalloCriticoJob $job): bool {
            return $job->payload->origen === 'frontend_pwa'
                && $job->payload->archivo === 'ReportesPanel'
                && $job->payload->rutaOMetodo === 'PWA /admin/reportes';
        });

        $log = AuditLog::query()
            ->where('modulo', 'sistema')
            ->where('accion', 'alerta_fallo_critico')
            ->latest('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame('frontend_pwa', $log->payload['origen'] ?? null);
    }

    public function test_usa_fallback_cuando_no_hay_admins_activos_y_no_quema_slots_sin_destinatarios(): void
    {
        Queue::fake();

        // Desactivar admin único para dejar 0 destinatarios en BD
        $this->adminActivo->update(['activo' => false]);
        config(['mail.alerts_fallback_to' => null, 'mail.bootstrap_admin_email' => null]);

        $reporter = app(CriticalErrorReporter::class);
        $makeError = static fn (): RuntimeException => new RuntimeException('Error sin destinatarios');

        // Sin destinatarios -> false y NO debe quemar dedup/ráfaga
        $this->assertFalse($reporter->report($makeError()));
        Queue::assertNotPushed(EnviarAlertaFalloCriticoJob::class);

        // Ahora configuramos fallback env -> el MISMO error sí debe poder enviarse inmediatamente
        config(['mail.alerts_fallback_to' => 'respaldo@birriaelmuneco.com, invalido']);
        $this->assertTrue($reporter->report($makeError()));

        Queue::assertPushed(EnviarAlertaFalloCriticoJob::class, function (EnviarAlertaFalloCriticoJob $job): bool {
            return $job->destinatarios === ['respaldo@birriaelmuneco.com'];
        });
    }

    public function test_endpoint_errores_criticos_aplica_rate_limit_429(): void
    {
        Queue::fake();

        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($this->gerente, 'sanctum')
                ->postJson('/api/v1/sistema/errores-criticos', [
                    'mensaje' => "Error cliente {$i}",
                ])
                ->assertStatus(202);
        }

        $this->actingAs($this->gerente, 'sanctum')
            ->postJson('/api/v1/sistema/errores-criticos', [
                'mensaje' => 'Error cliente 6 bloqueado por throttle',
            ])
            ->assertStatus(429);
    }
}
