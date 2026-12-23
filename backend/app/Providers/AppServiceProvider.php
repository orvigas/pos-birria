<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Seguridad\Models\PersonalAccessToken;
use App\Modules\Sistema\Jobs\EnviarAlertaFalloCriticoJob;
use App\Modules\Sistema\Services\CriticalErrorReporter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $isProduction = $this->app->isProduction();

        Model::shouldBeStrict(! $isProduction);
        DB::prohibitDestructiveCommands($isProduction);

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        RateLimiter::for('api', static function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(120)->by((string) $key);
        });

        RateLimiter::for('auth-login', static function (Request $request): Limit {
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(10)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('publico', static function (Request $request): Limit {
            return Limit::perMinute(60)->by((string) $request->ip());
        });

        RateLimiter::for('reportes-email', static function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(5)->by((string) $key);
        });

        RateLimiter::for('errores-criticos-client', static function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(5)->by((string) $key);
        });

        Queue::failing(static function (JobFailed $event): void {
            $jobName = $event->job->resolveName();
            if ($jobName === EnviarAlertaFalloCriticoJob::class || str_contains($jobName, 'EnviarAlertaFalloCriticoJob')) {
                return;
            }

            app(CriticalErrorReporter::class)->reportJobFailure(
                connectionName: $event->connectionName,
                jobName: $jobName,
                e: $event->exception,
                queue: $event->job->getQueue(),
                jobUuid: $event->job->uuid(),
            );
        });
    }
}
