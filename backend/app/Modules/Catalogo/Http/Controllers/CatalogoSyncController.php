<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Actions\ObtenerCatalogoSyncAction;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final readonly class CatalogoSyncController
{
    public function __invoke(Request $request, ObtenerCatalogoSyncAction $action): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar el catálogo.');
        }

        $since = null;
        $sinceRaw = $request->query('since');
        if (is_string($sinceRaw) && $sinceRaw !== '') {
            try {
                $since = CarbonImmutable::parse($sinceRaw);
            } catch (Throwable) {
                throw new DomainProblemException(422, 'SINCE_INVALIDO', 'El parámetro since debe ser una fecha ISO-8601 válida.');
            }
        }

        $data = $action->execute($since);
        $version = is_numeric($data['sync_version'] ?? null) ? (int) $data['sync_version'] : 1;

        // Para el hash de ETag excluimos synced_at para que sea determinista
        $hashable = $data;
        unset($hashable['synced_at']);
        $etag = "v{$version}-".substr(sha1((string) json_encode($hashable)), 0, 16);

        $response = response()->json(['data' => $data]);
        $response->setEtag($etag, weak: true);
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->headers->set('Vary', 'Authorization, Accept');

        if ($response->isNotModified($request)) {
            return $response;
        }

        return $response;
    }
}
