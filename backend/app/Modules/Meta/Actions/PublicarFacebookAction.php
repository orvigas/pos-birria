<?php

declare(strict_types=1);

namespace App\Modules\Meta\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Meta\Models\PublicacionFacebook;
use App\Modules\Meta\Services\FacebookFeedService;
use App\Support\Exceptions\DomainProblemException;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

final readonly class PublicarFacebookAction
{
    public function __construct(
        private FacebookFeedService $feedService,
        private AuditContextResolver $contextResolver,
    ) {}

    /**
     * @return array{page_id: string, token: string, version: string}
     */
    public function validarConfiguracion(): array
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

        $version = trim((string) config('facebook.graph_version', 'v26.0'));
        if ($version === '') {
            $version = 'v26.0';
        }

        return [
            'page_id' => $pageId,
            'token' => $token,
            'version' => $version,
        ];
    }

    public function normalizarImagenUrl(?string $imagenUrl): ?string
    {
        if ($imagenUrl === null) {
            return null;
        }

        $imagenLimpia = trim($imagenUrl);
        if ($imagenLimpia === '') {
            return null;
        }

        if (FacebookFeedService::sanitizarUrlHttps($imagenLimpia) === null) {
            throw new DomainProblemException(
                422,
                'IMAGEN_URL_INVALIDA',
                'La URL de la imagen debe ser una dirección https:// válida.',
            );
        }

        return $imagenLimpia;
    }

    public function validarVentanaProgramacion(CarbonInterface $programarPara): void
    {
        $ahora = now();
        $minimo = $ahora->copy()->addMinutes(10);
        $maximo = $ahora->copy()->addDays(30);

        if ($programarPara->lt($minimo) || $programarPara->gt($maximo)) {
            throw new DomainProblemException(
                422,
                'FACEBOOK_PROGRAMACION_INVALIDA',
                'La fecha programada debe estar entre 10 minutos y 30 días a partir de ahora.',
            );
        }
    }

    /**
     * @return array{
     *     id: string,
     *     permalink_url: string,
     *     con_imagen: bool,
     *     estado: string,
     *     programado_para: ?string,
     *     publicacion_id: int
     * }
     */
    public function ejecutar(
        string $mensaje,
        ?string $imagenUrl = null,
        ?int $usuarioId = null,
        ?int $productoId = null,
        ?CarbonInterface $programarPara = null,
        ?PublicacionFacebook $registroExistente = null,
    ): array {
        try {
            $config = $this->validarConfiguracion();
            $mensajeLimpio = trim($mensaje);
            $imagenLimpia = $this->normalizarImagenUrl($imagenUrl);

            if ($programarPara !== null) {
                $this->validarVentanaProgramacion($programarPara);
            }
        } catch (DomainProblemException $e) {
            if ($registroExistente !== null) {
                $this->marcarError($registroExistente, $e->getMessage());
            }
            throw $e;
        }

        $conImagen = $imagenLimpia !== null;
        $esProgramada = $programarPara !== null;

        $registro = $registroExistente ?? PublicacionFacebook::query()->create([
            'producto_id' => $productoId,
            'usuario_id' => $usuarioId,
            'mensaje' => $mensajeLimpio,
            'imagen_url' => $imagenLimpia,
            'estado' => PublicacionFacebook::ESTADO_PENDIENTE,
            'programado_para' => $programarPara,
            'con_imagen' => $conImagen,
        ]);

        try {
            $response = $programarPara !== null
                ? $this->publicarProgramada($config, $mensajeLimpio, $imagenLimpia, $programarPara)
                : $this->publicarInmediata($config, $mensajeLimpio, $imagenLimpia);
        } catch (DomainProblemException $e) {
            $this->marcarError($registro, $e->getMessage());
            throw $e;
        } catch (Throwable) {
            $detalle = 'No fue posible conectar con Meta Graph API en este momento. Intenta de nuevo.';
            $this->marcarError($registro, $detalle);
            throw new DomainProblemException(502, 'META_GRAPH_ERROR', $detalle);
        }

        if (! $response->successful()) {
            $detalle = $this->extraerMensajeErrorMeta($response, 'Meta Graph API rechazó la publicación.');
            $errorCompleto = "Error al publicar en Facebook: {$detalle}";
            $this->marcarError($registro, $errorCompleto);
            throw new DomainProblemException(502, 'META_GRAPH_ERROR', $errorCompleto);
        }

        $postIdRaw = $response->json('post_id') ?? $response->json('id');
        $postId = is_string($postIdRaw) ? trim($postIdRaw) : '';
        $permalinkUrl = $postId !== ''
            ? "https://www.facebook.com/{$postId}"
            : "https://www.facebook.com/{$config['page_id']}";

        $estadoFinal = $esProgramada
            ? PublicacionFacebook::ESTADO_PROGRAMADA
            : PublicacionFacebook::ESTADO_PUBLICADA;

        $registro->update([
            'estado' => $estadoFinal,
            'fb_post_id' => $postId !== '' ? $postId : null,
            'permalink_url' => $permalinkUrl,
            'con_imagen' => $conImagen,
            'error_mensaje' => null,
            'publicado_en' => $esProgramada ? null : now(),
        ]);

        if (! $esProgramada) {
            $this->feedService->limpiarCache();
        }

        $ctx = $this->contextResolver->resolve();
        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuarioId ?? $ctx['usuario_id'],
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => 'meta',
            'accion' => 'facebook_publicar',
            'paso' => $esProgramada ? 'programada' : 'publicado',
            'estado' => EstadoAuditLog::Ok,
            'entidad' => 'facebook_post',
            'entidad_id' => $postId !== '' ? $postId : null,
            'payload' => [
                'publicacion_id' => $registro->id,
                'producto_id' => $productoId,
                'con_imagen' => $conImagen,
                'estado' => $estadoFinal,
                'programado_para' => $programarPara?->toIso8601String(),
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
            'estado' => $estadoFinal,
            'programado_para' => $programarPara?->toIso8601String(),
            'publicacion_id' => $registro->id,
        ];
    }

    /**
     * @param  array{page_id: string, token: string, version: string}  $config
     */
    private function publicarInmediata(array $config, string $mensaje, ?string $imagenUrl): Response
    {
        $conImagen = $imagenUrl !== null;
        $endpoint = $conImagen
            ? "https://graph.facebook.com/{$config['version']}/{$config['page_id']}/photos"
            : "https://graph.facebook.com/{$config['version']}/{$config['page_id']}/feed";

        $payloadHttp = $conImagen
            ? [
                'url' => $imagenUrl,
                'caption' => $mensaje,
                'published' => true,
                'access_token' => $config['token'],
            ]
            : [
                'message' => $mensaje,
                'access_token' => $config['token'],
            ];

        return Http::timeout(12)->asForm()->post($endpoint, $payloadHttp);
    }

    /**
     * @param  array{page_id: string, token: string, version: string}  $config
     */
    private function publicarProgramada(
        array $config,
        string $mensaje,
        ?string $imagenUrl,
        CarbonInterface $programarPara,
    ): Response {
        $feedEndpoint = "https://graph.facebook.com/{$config['version']}/{$config['page_id']}/feed";
        $payloadFeed = [
            'message' => $mensaje,
            'published' => false,
            'scheduled_publish_time' => $programarPara->getTimestamp(),
            'unpublished_content_type' => 'SCHEDULED',
            'access_token' => $config['token'],
        ];

        if ($imagenUrl !== null) {
            $photosEndpoint = "https://graph.facebook.com/{$config['version']}/{$config['page_id']}/photos";
            $photoResponse = Http::timeout(12)->asForm()->post($photosEndpoint, [
                'url' => $imagenUrl,
                'published' => false,
                'temporary' => true,
                'access_token' => $config['token'],
            ]);

            if (! $photoResponse->successful()) {
                $detalle = $this->extraerMensajeErrorMeta($photoResponse, 'Meta Graph API rechazó la carga temporal de la imagen.');
                throw new DomainProblemException(502, 'META_GRAPH_ERROR', "Error al publicar en Facebook: {$detalle}");
            }

            $mediaFbidRaw = $photoResponse->json('id');
            $mediaFbid = is_string($mediaFbidRaw) ? trim($mediaFbidRaw) : '';
            if ($mediaFbid === '') {
                throw new DomainProblemException(
                    502,
                    'META_GRAPH_ERROR',
                    'Meta Graph API no devolvió un identificador de imagen para la publicación programada.',
                );
            }

            $payloadFeed['attached_media'] = json_encode(
                [['media_fbid' => $mediaFbid]],
                JSON_THROW_ON_ERROR,
            );
        }

        return Http::timeout(12)->asForm()->post($feedEndpoint, $payloadFeed);
    }

    private function extraerMensajeErrorMeta(Response $response, string $fallback): string
    {
        $metaError = $response->json('error.message');

        return is_string($metaError) && trim($metaError) !== ''
            ? trim($metaError)
            : $fallback;
    }

    private function marcarError(PublicacionFacebook $registro, string $mensaje): void
    {
        $registro->update([
            'estado' => PublicacionFacebook::ESTADO_ERROR,
            'error_mensaje' => mb_substr($mensaje, 0, 500),
        ]);
    }
}
