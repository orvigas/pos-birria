<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Http\Controllers;

use App\Modules\Seguridad\Models\PushSubscription;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class PushSubscriptionController
{
    public function vapidKey(): JsonResponse
    {
        return response()->json([
            'data' => [
                'public_key' => (string) config('webpush.public_key', ''),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var array{endpoint: string, keys: array{p256dh: string, auth: string}} $validated */
        $validated = $request->validate([
            'endpoint' => ['required', 'url', 'max:512'],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        /** @var Usuario $usuario */
        $usuario = $request->user();

        $terminalHeader = $request->header('X-Terminal-ID');
        $terminalId = is_numeric($terminalHeader) ? (int) $terminalHeader : null;
        if ($terminalId !== null && ! Terminal::query()->whereKey($terminalId)->exists()) {
            $terminalId = null;
        }

        $subscription = PushSubscription::query()->updateOrCreate(
            ['endpoint' => $validated['endpoint']],
            [
                'usuario_id' => $usuario->id,
                'terminal_id' => $terminalId,
                'p256dh' => $validated['keys']['p256dh'],
                'auth' => $validated['keys']['auth'],
            ],
        );

        return response()->json([
            'data' => [
                'id' => $subscription->id,
                'endpoint' => $subscription->endpoint,
                'terminal_id' => $subscription->terminal_id,
            ],
        ], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var array{endpoint: string} $validated */
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:512'],
        ]);

        /** @var Usuario $usuario */
        $usuario = $request->user();

        $deleted = PushSubscription::query()
            ->where('usuario_id', $usuario->id)
            ->where('endpoint', $validated['endpoint'])
            ->delete();

        return response()->json([
            'data' => [
                'deleted' => $deleted > 0,
            ],
        ]);
    }
}
