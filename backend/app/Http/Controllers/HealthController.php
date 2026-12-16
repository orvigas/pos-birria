<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

final class HealthController
{
    public function __invoke(): JsonResponse
    {
        $databaseOk = false;
        $redisOk = false;

        try {
            DB::select('SELECT 1');
            $databaseOk = true;
        } catch (Throwable) {
            $databaseOk = false;
        }

        try {
            $pong = Redis::connection()->ping();
            $redisOk = $pong === true || strtoupper((string) $pong) === 'PONG' || strtoupper((string) $pong) === '+PONG';
        } catch (Throwable) {
            $redisOk = false;
        }

        $allOk = $databaseOk && $redisOk;

        return response()->json([
            'status' => $allOk ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'timestamp' => now()->toIso8601String(),
            'checks' => [
                'database' => $databaseOk,
                'redis' => $redisOk,
            ],
        ], $allOk ? 200 : 503);
    }
}
