<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Http\Resources\HorarioResource;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final readonly class HorarioController
{
    public function index(Request $request): JsonResponse
    {
        $version = CatalogoCacheVersion::current();
        $cacheKey = "catalogo:horarios:v:{$version}";

        // Solo se cachea un array plano (serializable_classes => false en Laravel 13)
        /** @var list<array<string, mixed>> $items */
        $items = Cache::remember($cacheKey, now()->addMinutes(10), static function () use ($request): array {
            $horarios = Horario::query()
                ->activos()
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'hora_inicio', 'hora_fin', 'activo']);

            /** @var list<array<string, mixed>> $resolved */
            $resolved = HorarioResource::collection($horarios)->resolve($request);

            return $resolved;
        });

        $payload = ['data' => $items];
        $hash = substr(sha1((string) json_encode($payload)), 0, 16);
        $etag = "v{$version}-{$hash}";

        $response = response()->json($payload);
        $response->setEtag($etag, weak: true);
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->headers->set('Vary', 'Authorization, Accept');

        if ($response->isNotModified($request)) {
            return $response;
        }

        return $response;
    }
}
