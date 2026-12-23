<?php

declare(strict_types=1);

namespace App\Modules\Sistema\Services;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\Sistema\DTOs\CriticalErrorPayload;
use App\Modules\Sistema\Jobs\EnviarAlertaFalloCriticoJob;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerExceptionInterface;
use Throwable;

final readonly class CriticalErrorReporter
{
    private const int MAX_BURST_PER_WINDOW = 3;

    private const int BURST_WINDOW_MINUTES = 10;

    private const int MAX_STACK_FRAMES = 15;

    private const string CACHE_PREFIX = 'alertas:criticas:';

    public function __construct(
        private ConfiguracionService $configuracionService,
        private AuditContextResolver $contextResolver,
    ) {}

    /**
     * @param  array<string, mixed>  $extraContext
     */
    public function report(Throwable $e, array $extraContext = []): bool
    {
        try {
            if ($this->shouldIgnore($e)) {
                return false;
            }

            if (! $this->isEnabled()) {
                return false;
            }

            $clase = $e::class;
            $archivo = $this->relativePath($e->getFile());
            $linea = $e->getLine();
            $huella = hash('sha256', "{$clase}|{$archivo}|{$linea}");

            if (! $this->hasRateCapacity($huella)) {
                return false;
            }

            $destinatarios = $this->resolveRecipients();
            if ($destinatarios === []) {
                return false;
            }

            if (! $this->claimRateSlot($huella)) {
                return false;
            }

            $payload = new CriticalErrorPayload(
                origen: isset($extraContext['origen']) && is_string($extraContext['origen'])
                    ? $extraContext['origen']
                    : 'backend',
                entorno: (string) config('app.env', 'production'),
                ocurridoEn: now()->timezone('America/Mexico_City')->format('Y-m-d H:i:s T'),
                correlationId: $this->resolveCorrelationId(),
                huella: $huella,
                clase: $clase,
                mensaje: CriticalErrorPayload::sanitizeText($e->getMessage() !== '' ? $e->getMessage() : '(sin mensaje)', 800),
                archivo: $archivo,
                linea: $linea,
                rutaOMetodo: $this->resolveRouteOrMethod($extraContext),
                usuarioResumen: $this->resolveUserSummary(),
                stackFrames: $this->extractStackFrames($e),
                contextoSeguro: CriticalErrorPayload::sanitizeContext($extraContext),
            );

            return $this->dispatchAndAudit($payload, $destinatarios);
        } catch (Throwable $internal) {
            $this->safeLogInternalFailure($internal);

            return false;
        }
    }

    public function reportJobFailure(
        string $connectionName,
        string $jobName,
        Throwable $e,
        ?string $queue = null,
        ?string $jobUuid = null,
    ): bool {
        try {
            if ($jobName === EnviarAlertaFalloCriticoJob::class || str_contains($jobName, 'EnviarAlertaFalloCriticoJob')) {
                return false;
            }

            return $this->report($e, [
                'origen' => 'queue_job',
                'job' => $jobName,
                'connection' => $connectionName,
                'queue' => $queue,
                'job_uuid' => $jobUuid,
            ]);
        } catch (Throwable $internal) {
            $this->safeLogInternalFailure($internal);

            return false;
        }
    }

    public function reportFrontendError(
        string $mensaje,
        ?string $ruta = null,
        ?string $componente = null,
        ?string $stack = null,
        ?Usuario $usuario = null,
    ): bool {
        try {
            if (! $this->isEnabled()) {
                return false;
            }

            $mensajeSeguro = CriticalErrorPayload::sanitizeText($mensaje, 500);
            $rutaSegura = $ruta !== null ? CriticalErrorPayload::sanitizeText($ruta, 255) : null;
            $componenteSeguro = $componente !== null ? CriticalErrorPayload::sanitizeText($componente, 120) : null;

            $huella = hash('sha256', sprintf(
                'frontend|%s|%s|%s',
                $mensajeSeguro,
                $componenteSeguro ?? '',
                $rutaSegura ?? '',
            ));

            if (! $this->hasRateCapacity($huella)) {
                return false;
            }

            $destinatarios = $this->resolveRecipients();
            if ($destinatarios === []) {
                return false;
            }

            if (! $this->claimRateSlot($huella)) {
                return false;
            }

            $frames = [];
            if ($stack !== null && trim($stack) !== '') {
                $lines = preg_split('/\r\n|\r|\n/', trim($stack)) ?: [];
                foreach (array_slice($lines, 0, self::MAX_STACK_FRAMES) as $line) {
                    $trimmed = trim($line);
                    if ($trimmed !== '') {
                        $frames[] = CriticalErrorPayload::sanitizeText($trimmed, 300);
                    }
                }
            }

            $payload = new CriticalErrorPayload(
                origen: 'frontend_pwa',
                entorno: (string) config('app.env', 'production'),
                ocurridoEn: now()->timezone('America/Mexico_City')->format('Y-m-d H:i:s T'),
                correlationId: $this->resolveCorrelationId(),
                huella: $huella,
                clase: 'FrontendFatalError',
                mensaje: $mensajeSeguro,
                archivo: $componenteSeguro ?? 'PWA',
                linea: 0,
                rutaOMetodo: $rutaSegura !== null ? "PWA {$rutaSegura}" : 'PWA',
                usuarioResumen: $this->formatUserSummary($usuario),
                stackFrames: $frames,
                contextoSeguro: CriticalErrorPayload::sanitizeContext([
                    'componente' => $componenteSeguro,
                    'ruta' => $rutaSegura,
                ]),
            );

            return $this->dispatchAndAudit($payload, $destinatarios);
        } catch (Throwable $internal) {
            $this->safeLogInternalFailure($internal);

            return false;
        }
    }

    public function shouldIgnore(Throwable $e): bool
    {
        if (
            $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
            || $e instanceof ModelNotFoundException
            || $e instanceof ThrottleRequestsException
            || $e instanceof MailerExceptionInterface
        ) {
            return true;
        }

        if ($e instanceof DomainProblemException && $e->status < 500) {
            return true;
        }

        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
            return true;
        }

        // Evita loops si una excepción de Mailer viene envuelta en otra excepción
        $prev = $e->getPrevious();
        for ($depth = 0; $prev !== null && $depth < 5; $depth++) {
            if ($prev instanceof MailerExceptionInterface) {
                return true;
            }
            $prev = $prev->getPrevious();
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function resolveRecipients(): array
    {
        $emails = [];

        try {
            /** @var list<string> $adminEmails */
            $adminEmails = Usuario::query()
                ->activos()
                ->role('administrador', 'sanctum')
                ->whereNotNull('email')
                ->pluck('email')
                ->all();

            foreach ($adminEmails as $email) {
                $emails[] = $email;
            }
        } catch (Throwable) {
            // Si la BD está caída, continuamos con correos de respaldo.
        }

        try {
            $extraRaw = $this->configuracionService->getString('notificaciones.alertas_correos_extra', '');
            if ($extraRaw !== '') {
                $parts = preg_split('/[,;\s]+/', $extraRaw) ?: [];
                foreach ($parts as $part) {
                    if ($part !== '') {
                        $emails[] = $part;
                    }
                }
            }
        } catch (Throwable) {
            // Ignorar si configuración no es accesible.
        }

        $validated = $this->sanitizeEmailList($emails);
        if ($validated !== []) {
            return $validated;
        }

        // Fallback cuando BD está caída o no hay administradores con correo válido
        $fallbacks = [];
        $fallbackEnv = config('mail.alerts_fallback_to');
        if (is_string($fallbackEnv) && $fallbackEnv !== '') {
            $parts = preg_split('/[,;\s]+/', $fallbackEnv) ?: [];
            foreach ($parts as $part) {
                $fallbacks[] = $part;
            }
        }

        $bootstrapEmail = config('mail.bootstrap_admin_email');
        if (is_string($bootstrapEmail) && $bootstrapEmail !== '') {
            $fallbacks[] = $bootstrapEmail;
        }

        return $this->sanitizeEmailList($fallbacks);
    }

    private function isEnabled(): bool
    {
        try {
            return $this->configuracionService->getBool('notificaciones.alertas_criticas_activas', true);
        } catch (Throwable) {
            return true;
        }
    }

    private function cooldownMinutes(): int
    {
        try {
            return max(1, $this->configuracionService->getInt('notificaciones.alertas_cooldown_min', 15));
        } catch (Throwable) {
            return 15;
        }
    }

    private function hasRateCapacity(string $huella): bool
    {
        try {
            $burstKey = self::CACHE_PREFIX.'rafaga';
            $currentBurst = Cache::get($burstKey, 0);
            if (is_numeric($currentBurst) && (int) $currentBurst >= self::MAX_BURST_PER_WINDOW) {
                return false;
            }

            $dedupKey = self::CACHE_PREFIX.'dedup:'.$huella;
            if (Cache::has($dedupKey)) {
                return false;
            }

            return true;
        } catch (Throwable) {
            return true;
        }
    }

    private function claimRateSlot(string $huella): bool
    {
        try {
            $burstKey = self::CACHE_PREFIX.'rafaga';
            $dedupKey = self::CACHE_PREFIX.'dedup:'.$huella;
            $cooldown = $this->cooldownMinutes();

            if (! Cache::add($dedupKey, 1, now()->addMinutes($cooldown))) {
                return false;
            }

            if (! Cache::add($burstKey, 1, now()->addMinutes(self::BURST_WINDOW_MINUTES))) {
                $count = (int) Cache::increment($burstKey);
                if ($count > self::MAX_BURST_PER_WINDOW) {
                    Cache::forget($dedupKey);

                    return false;
                }
            }

            return true;
        } catch (Throwable) {
            // Si Redis/Cache falla, permitir envío controlado sin bloquear
            return true;
        }
    }

    /**
     * @param  list<string>  $destinatarios
     */
    private function dispatchAndAudit(CriticalErrorPayload $payload, array $destinatarios): bool
    {
        EnviarAlertaFalloCriticoJob::dispatch($payload, $destinatarios);

        try {
            $ctx = $this->contextResolver->resolve();
            AuditLog::query()->create([
                'correlation_id' => $payload->correlationId,
                'usuario_id' => $ctx['usuario_id'],
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $ctx['terminal_id'],
                'modulo' => 'sistema',
                'accion' => 'alerta_fallo_critico',
                'paso' => 'encolada',
                'estado' => EstadoAuditLog::Error,
                'payload' => [
                    'origen' => $payload->origen,
                    'huella' => $payload->huella,
                    'clase' => $payload->clase,
                    'archivo' => $payload->archivo,
                    'linea' => $payload->linea,
                    'ruta_o_metodo' => $payload->rutaOMetodo,
                    'destinatarios_count' => count($destinatarios),
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
                'motivo' => CriticalErrorPayload::sanitizeText($payload->mensaje, 250),
            ]);
        } catch (Throwable) {
            // Si la BD está caída, el job ya fue encolado en Redis.
        }

        return true;
    }

    /**
     * @param  list<string>  $rawEmails
     * @return list<string>
     */
    private function sanitizeEmailList(array $rawEmails): array
    {
        $clean = [];
        foreach ($rawEmails as $raw) {
            $normalized = mb_strtolower(trim($raw));
            if ($normalized !== '' && filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false) {
                $clean[$normalized] = $normalized;
            }
        }

        return array_values($clean);
    }

    private function resolveCorrelationId(): string
    {
        $fromContext = Context::get('correlation_id');
        if (is_string($fromContext) && $fromContext !== '') {
            return $fromContext;
        }

        if (app()->bound('request')) {
            $request = app('request');
            $attr = $request->attributes->get('correlation_id');
            if (is_string($attr) && $attr !== '') {
                return $attr;
            }
        }

        return (string) Str::uuid();
    }

    /**
     * @param  array<string, mixed>  $extraContext
     */
    private function resolveRouteOrMethod(array $extraContext): ?string
    {
        if (isset($extraContext['job']) && is_string($extraContext['job'])) {
            return 'JOB '.$extraContext['job'];
        }

        if (app()->runningInConsole()) {
            return 'CLI';
        }

        if (app()->bound('request')) {
            $request = app('request');

            return sprintf('%s %s', $request->getMethod(), $request->getPathInfo());
        }

        return null;
    }

    private function resolveUserSummary(): ?string
    {
        try {
            $user = Auth::guard('sanctum')->user() ?? Auth::user();
            if ($user instanceof Usuario) {
                return $this->formatUserSummary($user);
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    private function formatUserSummary(?Usuario $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $roles = [];
        try {
            $roles = $user->getRoleNames()->all();
        } catch (Throwable) {
            $roles = [];
        }

        $rolStr = $roles !== [] ? implode(',', $roles) : 'sin-rol';

        return sprintf('#%d %s (%s)', $user->id, $user->nombre, $rolStr);
    }

    /**
     * @return list<string>
     */
    private function extractStackFrames(Throwable $e): array
    {
        $frames = [];
        foreach (array_slice($e->getTrace(), 0, self::MAX_STACK_FRAMES) as $idx => $frame) {
            $file = isset($frame['file']) ? $this->relativePath($frame['file']) : '[internal]';
            $line = isset($frame['line']) ? (string) $frame['line'] : '0';
            $class = isset($frame['class']) ? $frame['class'].($frame['type'] ?? '::') : '';
            $function = $frame['function'];

            $frames[] = CriticalErrorPayload::sanitizeText("#{$idx} {$file}:{$line} {$class}{$function}()", 300);
        }

        return $frames;
    }

    private function relativePath(string $path): string
    {
        $base = base_path();
        if (str_starts_with($path, $base)) {
            return ltrim(substr($path, strlen($base)), '/\\');
        }

        return $path;
    }

    private function safeLogInternalFailure(Throwable $internal): void
    {
        try {
            Log::warning('CriticalErrorReporter fallo interno controlado', [
                'exception' => $internal::class,
                'message' => $internal->getMessage(),
            ]);
        } catch (Throwable) {
            // Última línea de defensa: nunca propagar excepciones desde el reporter.
        }
    }
}
