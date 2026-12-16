<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class CorrelationIdMiddleware
{
    public const HEADER = 'X-Correlation-ID';

    public const TERMINAL_HEADER = 'X-Terminal-ID';

    public function handle(Request $request, Closure $next): Response
    {
        $incoming = $request->header(self::HEADER);
        $correlationId = is_string($incoming) && $incoming !== ''
            ? substr($incoming, 0, 128)
            : (string) Str::uuid();

        $request->attributes->set('correlation_id', $correlationId);

        Context::add([
            'correlation_id' => $correlationId,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $terminalHeader = $request->header(self::TERMINAL_HEADER);
        if (is_string($terminalHeader) && ctype_digit($terminalHeader)) {
            Context::add('terminal_id', (int) $terminalHeader);
        }

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set(self::HEADER, $correlationId);

        return $response;
    }
}
