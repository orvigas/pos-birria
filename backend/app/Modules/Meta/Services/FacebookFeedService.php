<?php

declare(strict_types=1);

namespace App\Modules\Meta\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

final readonly class FacebookFeedService
{
    public function estaConfigurado(): bool
    {
        return $this->pageId() !== '' && $this->pageToken() !== '';
    }

    /**
     * @return array{
     *     configurado: bool,
     *     posts: list<array{
     *         id: string,
     *         mensaje: string,
     *         creado_en: ?string,
     *         permalink_url: string,
     *         imagen_url: ?string
     *     }>,
     *     actualizado_en: ?string,
     *     origen: string
     * }
     */
    public function obtenerFeed(int $limite = 6): array
    {
        $limiteSeguro = max(1, min(12, $limite));
        $pageId = $this->pageId();
        $token = $this->pageToken();

        if ($pageId === '' || $token === '') {
            return [
                'configurado' => false,
                'posts' => [],
                'actualizado_en' => null,
                'origen' => 'sin_configurar',
            ];
        }

        $freshKey = $this->freshCacheKey($pageId, $limiteSeguro);
        $staleKey = $this->staleCacheKey($pageId, $limiteSeguro);

        $cached = Cache::get($freshKey);
        if (is_array($cached) && isset($cached['posts']) && is_array($cached['posts'])) {
            /** @var array{configurado: bool, posts: list<array{id: string, mensaje: string, creado_en: ?string, permalink_url: string, imagen_url: ?string}>, actualizado_en: ?string, origen: string} $cached */
            return $cached;
        }

        $version = $this->graphVersion();
        $cacheTtl = max(60, (int) config('facebook.cache_ttl_sec', 1200));
        $staleTtl = max($cacheTtl, (int) config('facebook.stale_ttl_sec', 86400));

        try {
            $response = Http::timeout(8)->get(
                "https://graph.facebook.com/{$version}/{$pageId}/posts",
                [
                    'fields' => 'id,message,created_time,permalink_url,full_picture',
                    'limit' => $limiteSeguro,
                    'access_token' => $token,
                ],
            );

            if ($response->successful()) {
                $rawPosts = $response->json('data');
                $posts = $this->normalizarPosts(is_array($rawPosts) ? $rawPosts : []);
                $ahora = now()->toIso8601String();

                $payload = [
                    'configurado' => true,
                    'posts' => $posts,
                    'actualizado_en' => $ahora,
                    'origen' => 'meta',
                ];

                Cache::put($freshKey, $payload, $cacheTtl);
                Cache::put($staleKey, [...$payload, 'origen' => 'stale'], $staleTtl);

                return $payload;
            }
        } catch (Throwable) {
            // Fallback seguro al respaldo stale o lista vacía sin lanzar 500
        }

        $stale = Cache::get($staleKey);
        if (is_array($stale) && isset($stale['posts']) && is_array($stale['posts'])) {
            /** @var array{configurado: bool, posts: list<array{id: string, mensaje: string, creado_en: ?string, permalink_url: string, imagen_url: ?string}>, actualizado_en: ?string, origen: string} $stale */
            $stale['origen'] = 'stale';

            return $stale;
        }

        return [
            'configurado' => true,
            'posts' => [],
            'actualizado_en' => null,
            'origen' => 'error',
        ];
    }

    public function limpiarCache(): void
    {
        $pageId = $this->pageId();
        if ($pageId === '') {
            return;
        }

        for ($limite = 1; $limite <= 12; $limite++) {
            Cache::forget($this->freshCacheKey($pageId, $limite));
            Cache::forget($this->staleCacheKey($pageId, $limite));
        }
    }

    public static function sanitizarUrlHttps(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        $limpia = trim($valor);
        if ($limpia === '') {
            return null;
        }

        if (filter_var($limpia, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        if (parse_url($limpia, PHP_URL_SCHEME) !== 'https') {
            return null;
        }

        return $limpia;
    }

    /**
     * @param  array<mixed>  $rawPosts
     * @return list<array{
     *     id: string,
     *     mensaje: string,
     *     creado_en: ?string,
     *     permalink_url: string,
     *     imagen_url: ?string
     * }>
     */
    private function normalizarPosts(array $rawPosts): array
    {
        $normalizados = [];

        foreach ($rawPosts as $item) {
            if (! is_array($item)) {
                continue;
            }

            $id = isset($item['id']) && is_string($item['id']) ? trim($item['id']) : '';
            if ($id === '') {
                continue;
            }

            $mensaje = isset($item['message']) && is_string($item['message']) ? trim($item['message']) : '';
            $imagenUrl = self::sanitizarUrlHttps($item['full_picture'] ?? null);

            if ($mensaje === '' && $imagenUrl === null) {
                continue;
            }

            $permalinkUrl = self::sanitizarUrlHttps($item['permalink_url'] ?? null)
                ?? "https://www.facebook.com/{$id}";
            $creadoEn = isset($item['created_time']) && is_string($item['created_time']) && trim($item['created_time']) !== ''
                ? trim($item['created_time'])
                : null;

            $normalizados[] = [
                'id' => $id,
                'mensaje' => $mensaje,
                'creado_en' => $creadoEn,
                'permalink_url' => $permalinkUrl,
                'imagen_url' => $imagenUrl,
            ];
        }

        return $normalizados;
    }

    private function pageId(): string
    {
        return trim((string) config('facebook.page_id', ''));
    }

    private function pageToken(): string
    {
        return trim((string) config('facebook.page_token', ''));
    }

    private function graphVersion(): string
    {
        $version = trim((string) config('facebook.graph_version', 'v26.0'));

        return $version !== '' ? $version : 'v26.0';
    }

    private function freshCacheKey(string $pageId, int $limite): string
    {
        return "facebook:feed:{$pageId}:{$limite}";
    }

    private function staleCacheKey(string $pageId, int $limite): string
    {
        return "facebook:feed:stale:{$pageId}:{$limite}";
    }
}
