<?php

declare(strict_types=1);

namespace App\Modules\Meta\Http\Controllers;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Meta\Actions\PublicarFacebookAction;
use App\Modules\Meta\Jobs\PublicarFacebookJob;
use App\Modules\Meta\Models\PublicacionFacebook;
use App\Modules\Meta\Services\FacebookFeedService;
use App\Modules\Seguridad\Models\Usuario;
use Carbon\CarbonImmutable;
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

    public function publicaciones(Request $request): JsonResponse
    {
        $items = PublicacionFacebook::query()
            ->with([
                'producto:id,nombre',
                'usuario:id,nombre',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(static fn (PublicacionFacebook $p): array => [
                'id' => $p->id,
                'producto_id' => $p->producto_id,
                'producto_nombre' => $p->producto?->nombre,
                'usuario_id' => $p->usuario_id,
                'usuario_nombre' => $p->usuario?->nombre,
                'mensaje' => $p->mensaje,
                'imagen_url' => $p->imagen_url,
                'estado' => $p->estado,
                'programado_para' => $p->programado_para?->toIso8601String(),
                'fb_post_id' => $p->fb_post_id,
                'permalink_url' => $p->permalink_url,
                'con_imagen' => $p->con_imagen,
                'error_mensaje' => $p->error_mensaje,
                'publicado_en' => $p->publicado_en?->toIso8601String(),
                'created_at' => $p->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'data' => $items,
        ])->header('Cache-Control', 'no-store');
    }

    public function publicar(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        /** @var array{mensaje: string, imagen_url?: ?string, producto_id?: ?int, programar_para?: ?string, encolar?: ?bool} $validated */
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
            'producto_id' => ['nullable', 'integer', 'exists:pgsql.catalogo.productos,id'],
            'programar_para' => ['nullable', 'date'],
            'encolar' => ['nullable', 'boolean'],
        ]);

        $programarPara = isset($validated['programar_para'])
            ? CarbonImmutable::parse($validated['programar_para'])
            : null;
        $productoId = $validated['producto_id'] ?? null;
        $encolar = (bool) ($validated['encolar'] ?? false);

        if ($encolar) {
            $this->publicarAction->validarConfiguracion();
            $imagenLimpia = $this->publicarAction->normalizarImagenUrl($validated['imagen_url'] ?? null);
            if ($programarPara !== null) {
                $this->publicarAction->validarVentanaProgramacion($programarPara);
            }

            $registro = PublicacionFacebook::query()->create([
                'producto_id' => $productoId,
                'usuario_id' => $usuario->id,
                'mensaje' => trim($validated['mensaje']),
                'imagen_url' => $imagenLimpia,
                'estado' => PublicacionFacebook::ESTADO_PENDIENTE,
                'programado_para' => $programarPara,
                'con_imagen' => $imagenLimpia !== null,
            ]);

            PublicarFacebookJob::dispatch($registro->id);

            return response()->json([
                'data' => [
                    'id' => '',
                    'publicacion_id' => $registro->id,
                    'estado' => $registro->estado,
                    'encolado' => true,
                    'con_imagen' => $registro->con_imagen,
                    'programado_para' => $programarPara?->toIso8601String(),
                    'permalink_url' => null,
                ],
            ], 202)->header('Cache-Control', 'no-store');
        }

        $resultado = $this->publicarAction->ejecutar(
            mensaje: $validated['mensaje'],
            imagenUrl: $validated['imagen_url'] ?? null,
            usuarioId: $usuario->id,
            productoId: $productoId,
            programarPara: $programarPara,
        );

        return response()->json([
            'data' => $resultado,
        ], 201)->header('Cache-Control', 'no-store');
    }
}
