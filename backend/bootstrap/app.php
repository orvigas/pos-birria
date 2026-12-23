<?php

declare(strict_types=1);

use App\Http\Middleware\ApiSecurityAndCacheHeaders;
use App\Http\Middleware\CorrelationIdMiddleware;
use App\Modules\Sistema\Services\CriticalErrorReporter;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '*'));
        $middleware->api(
            prepend: [CorrelationIdMiddleware::class],
            append: [ApiSecurityAndCacheHeaders::class],
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(static function (Throwable $e): void {
            app(CriticalErrorReporter::class)->report($e);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $buildProblem = static function (
            Request $request,
            int $status,
            string $errorCode,
            string $detail,
            ?string $title = null,
            array $errors = [],
            array $headers = [],
            array $details = [],
        ): JsonResponse {
            $correlationId = $request->attributes->get('correlation_id')
                ?? Context::get('correlation_id');

            $body = [
                'type' => 'https://pos-birria.local/errors/'.strtolower($errorCode),
                'title' => $title ?? (Response::$statusTexts[$status] ?? 'Error'),
                'status' => $status,
                'detail' => $detail,
                'instance' => $request->getRequestUri(),
                'error_code' => $errorCode,
                'correlation_id' => is_string($correlationId) ? $correlationId : null,
            ];

            if ($errors !== []) {
                $body['errors'] = $errors;
            }

            if ($details !== []) {
                $body['details'] = $details;
            }

            return response()
                ->json($body, $status, array_merge($headers, ['Content-Type' => 'application/problem+json']));
        };

        $exceptions->render(function (DomainProblemException $e, Request $request) use ($buildProblem): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return $buildProblem($request, $e->status, $e->errorCode, $e->detail, $e->title, $e->errors, $e->headers, $e->details);
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($buildProblem): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return $buildProblem(
                $request,
                422,
                'VALIDACION_FALLIDA',
                $e->getMessage(),
                'Error de validación',
                $e->errors(),
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($buildProblem): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return $buildProblem($request, 401, 'NO_AUTENTICADO', 'Autenticación requerida.');
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($buildProblem): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $status = $e->getStatusCode();

            return $buildProblem(
                $request,
                $status,
                'HTTP_'.$status,
                $e->getMessage() !== '' ? $e->getMessage() : (Response::$statusTexts[$status] ?? 'Error HTTP'),
                null,
                [],
                $e->getHeaders(),
            );
        });
    })->create();
