<?php

declare(strict_types=1);

namespace App\Modules\Meta\Http\Controllers;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Meta\Actions\PublicarFacebookAction;
use App\Modules\Meta\Services\FacebookFeedService;
use App\Modules\Seguridad\Models\Usuario;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class FacebookAdminController
{
    public function __construct(
        private FacebookFeedService $feedService,
        private PublicarFacebookAction $publicarAction,
        private ConfiguracionService $configuracion,
    ) {}

    public function estado(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'configurado' => $this->feedService->estaConfigurado(),
                'facebook_url' => $this->configuracion->getString('negocio.facebook_url', ''),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function publicar(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        /** @var array{mensaje: string, imagen_url?: ?string} $validated */
        $validated = $request->validate([
            'mensaje' => ['required', 'string', 'min:3', 'max:2000'],
            'imagen_url' => [
                'nullable',
                'string',
                'max:1000',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || (is_string($value) && trim($value) === '')) {
                        return;
                    }

                    if (FacebookFeedService::sanitizarUrlHttps($value) === null) {
                        $fail('La URL de la imagen debe ser una dirección https:// válida.');
                    }
                },
            ],
        ]);

        $resultado = $this->publicarAction->ejecutar(
            mensaje: $validated['mensaje'],
            imagenUrl: $validated['imagen_url'] ?? null,
            usuarioId: $usuario->id,
        );

        return response()->json([
            'data' => $resultado,
        ], 201)->header('Cache-Control', 'no-store');
    }
}
