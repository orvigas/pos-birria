<?php

declare(strict_types=1);

namespace App\Modules\Meta\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Meta\Services\FacebookFeedService;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\Http;
use Throwable;

final readonly class PublicarFacebookAction
{
    public function __construct(
        private FacebookFeedService $feedService,
        private AuditContextResolver $contextResolver,
    ) {}

    /**
     * @return array{
     *     id: string,
     *     permalink_url: string,
     *     con_imagen: bool
     * }
     */
    public function ejecutar(string $mensaje, ?string $imagenUrl = null, ?int $usuarioId = null): array
    {
        $pageId = trim((string) config('facebook.page_id', ''));
        $token = trim((string) config('facebook.page_token', ''));

        if ($pageId === '' || $token === '') {
            throw new DomainProblemException(
                422,
                'FACEBOOK_NO_CONFIGURADO',
                'Configura META_FACEBOOK_PAGE_ID y META_FACEBOOK_PAGE_TOKEN en el servidor para habilitar la publicación directa.',
            );
        }

        $mensajeLimpio = trim($mensaje);
        $imagenLimpia = $imagenUrl !== null ? trim($imagenUrl) : null;
        if ($imagenLimpia === '') {
            $imagenLimpia = null;
        }

        if ($imagenLimpia !== null && FacebookFeedService::sanitizarUrlHttps($imagenLimpia) === null) {
            throw new DomainProblemException(
                422,
                'IMAGEN_URL_INVALIDA',
                'La URL de la imagen debe ser una dirección https:// válida.',
            );
        }

        $version = trim((string) config('facebook.graph_version', 'v26.0'));
        if ($version === '') {
            $version = 'v26.0';
        }

        $conImagen = $imagenLimpia !== null;
        $endpoint = $conImagen
            ? "https://graph.facebook.com/{$version}/{$pageId}/photos"
            : "https://graph.facebook.com/{$version}/{$pageId}/feed";

        $payloadHttp = $conImagen
            ? [
                'url' => $imagenLimpia,
                'caption' => $mensajeLimpio,
                'published' => true,
                'access_token' => $token,
            ]
            : [
                'message' => $mensajeLimpio,
                'access_token' => $token,
            ];

        try {
            $response = Http::timeout(12)->asForm()->post($endpoint, $payloadHttp);
        } catch (Throwable) {
            throw new DomainProblemException(
                502,
                'META_GRAPH_ERROR',
                'No fue posible conectar con Meta Graph API en este momento. Intenta de nuevo.',
            );
        }

        if (! $response->successful()) {
            $metaError = $response->json('error.message');
            $detalle = is_string($metaError) && trim($metaError) !== ''
                ? trim($metaError)
                : 'Meta Graph API rechazó la publicación.';

            throw new DomainProblemException(
                502,
                'META_GRAPH_ERROR',
                "Error al publicar en Facebook: {$detalle}",
            );
        }

        $postIdRaw = $response->json('post_id') ?? $response->json('id');
        $postId = is_string($postIdRaw) ? trim($postIdRaw) : '';
        $permalinkUrl = $postId !== ''
            ? "https://www.facebook.com/{$postId}"
            : "https://www.facebook.com/{$pageId}";

        $this->feedService->limpiarCache();

        $ctx = $this->contextResolver->resolve();
        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuarioId ?? $ctx['usuario_id'],
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => 'meta',
            'accion' => 'facebook_publicar',
            'paso' => 'publicado',
            'estado' => EstadoAuditLog::Ok,
            'entidad' => 'facebook_post',
            'entidad_id' => $postId !== '' ? $postId : null,
            'payload' => [
                'con_imagen' => $conImagen,
                'permalink_url' => $permalinkUrl,
                'longitud_mensaje' => mb_strlen($mensajeLimpio),
            ],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);

        return [
            'id' => $postId,
            'permalink_url' => $permalinkUrl,
            'con_imagen' => $conImagen,
        ];
    }
}
