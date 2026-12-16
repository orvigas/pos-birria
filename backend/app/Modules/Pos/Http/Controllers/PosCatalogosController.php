<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Mesa;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\MotivoCancelacion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class PosCatalogosController
{
    public function __invoke(Request $request, CatalogoCacheVersion $cacheVersion): JsonResponse|Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar catálogos del POS.');
        }

        $version = $cacheVersion->current();

        /** @var array<string, mixed> $payload */
        $payload = Cache::remember("pos:catalogos:v{$version}", now()->addMinutes(15), static function (): array {
            return [
                'canales_venta' => CanalVenta::query()
                    ->where('activo', true)
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (CanalVenta $c): array => [
                        'id' => $c->id,
                        'codigo' => $c->codigo,
                        'nombre' => $c->nombre,
                        'requiere_mesa' => $c->requiere_mesa,
                    ])
                    ->values()
                    ->all(),
                'mesas' => Mesa::query()
                    ->where('activa', true)
                    ->orderBy('codigo')
                    ->get()
                    ->map(static fn (Mesa $m): array => [
                        'id' => $m->id,
                        'codigo' => $m->codigo,
                        'nombre' => $m->nombre,
                        'capacidad' => $m->capacidad,
                    ])
                    ->values()
                    ->all(),
                'metodos_pago' => MetodoPago::query()
                    ->where('activo', true)
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (MetodoPago $mp): array => [
                        'id' => $mp->id,
                        'codigo' => $mp->codigo,
                        'nombre' => $mp->nombre,
                        'requiere_referencia' => $mp->requiere_referencia,
                        'es_efectivo' => $mp->es_efectivo,
                    ])
                    ->values()
                    ->all(),
                'motivos_cancelacion' => MotivoCancelacion::query()
                    ->where('activo', true)
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (MotivoCancelacion $mc): array => [
                        'id' => $mc->id,
                        'nombre' => $mc->nombre,
                        'reingresa_stock_default' => $mc->reingresa_stock_default,
                    ])
                    ->values()
                    ->all(),
                'estados_orden' => EstadoOrden::query()
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (EstadoOrden $e): array => [
                        'id' => $e->id,
                        'codigo' => $e->codigo,
                        'nombre' => $e->nombre,
                    ])
                    ->values()
                    ->all(),
            ];
        });

        $etag = 'W/"'.sha1(json_encode($payload, JSON_THROW_ON_ERROR)).'"';
        $headers = [
            'ETag' => $etag,
            'Cache-Control' => 'private, no-cache',
            'Vary' => 'Authorization, Accept',
        ];

        $ifNoneMatch = trim((string) $request->header('If-None-Match', ''));
        if ($ifNoneMatch === $etag || $ifNoneMatch === substr($etag, 2)) {
            return response('', 304)->withHeaders($headers);
        }

        return response()->json(['data' => $payload])->withHeaders($headers);
    }
}
