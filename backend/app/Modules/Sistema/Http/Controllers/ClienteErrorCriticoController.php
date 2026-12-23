<?php

declare(strict_types=1);

namespace App\Modules\Sistema\Http\Controllers;

use App\Modules\Seguridad\Models\Usuario;
use App\Modules\Sistema\Services\CriticalErrorReporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ClienteErrorCriticoController
{
    public function __invoke(Request $request, CriticalErrorReporter $reporter): JsonResponse
    {
        /** @var array{mensaje: string, ruta?: ?string, componente?: ?string, stack?: ?string} $validated */
        $validated = $request->validate([
            'mensaje' => ['required', 'string', 'max:500'],
            'ruta' => ['nullable', 'string', 'max:255'],
            'componente' => ['nullable', 'string', 'max:120'],
            'stack' => ['nullable', 'string', 'max:4000'],
        ]);

        $usuario = $request->user();

        $reportado = $reporter->reportFrontendError(
            mensaje: $validated['mensaje'],
            ruta: $validated['ruta'] ?? null,
            componente: $validated['componente'] ?? null,
            stack: $validated['stack'] ?? null,
            usuario: $usuario instanceof Usuario ? $usuario : null,
        );

        return response()->json([
            'data' => [
                'reportado' => $reportado,
            ],
        ], 202)->header('Cache-Control', 'no-store');
    }
}
