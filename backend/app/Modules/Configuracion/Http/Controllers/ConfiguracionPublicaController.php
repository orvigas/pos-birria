<?php

declare(strict_types=1);

namespace App\Modules\Configuracion\Http\Controllers;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Configuracion\Support\ConfiguracionCacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class ConfiguracionPublicaController
{
    public function __construct(
        private ConfiguracionService $configuracion,
    ) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        $version = ConfiguracionCacheVersion::current();
        $data = $this->configuracion->publicMap();
        $hash = substr(sha1((string) json_encode($data, JSON_THROW_ON_ERROR)), 0, 16);
        $etag = "W/\"cfg-v{$version}-{$hash}\"";
        $headers = [
            'ETag' => $etag,
            'Cache-Control' => 'public, max-age=60, stale-while-revalidate=300',
            'Vary' => 'Accept',
        ];

        $ifNoneMatch = trim((string) $request->header('If-None-Match', ''));
        if ($ifNoneMatch === $etag || $ifNoneMatch === substr($etag, 2)) {
            return response('', 304)->withHeaders($headers);
        }

        return response()->json(['data' => $data])->withHeaders($headers);
    }
}
