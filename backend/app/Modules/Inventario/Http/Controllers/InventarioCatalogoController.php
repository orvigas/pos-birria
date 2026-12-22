<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Http\Controllers;

use App\Modules\Inventario\Models\ConversionGlobal;
use App\Modules\Inventario\Models\InsumoCategoria;
use App\Modules\Inventario\Models\Proveedor;
use App\Modules\Inventario\Models\UnidadMedida;
use App\Modules\Inventario\Support\InventarioCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

final readonly class InventarioCatalogoController
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('inventario.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar catálogos de inventario.');
        }

        $version = InventarioCacheVersion::current();

        /** @var array<string, mixed> $payload */
        $payload = Cache::remember("inventario:catalogos:v{$version}", now()->addMinutes(15), static function (): array {
            return [
                'categorias' => InsumoCategoria::query()
                    ->orderBy('nombre')
                    ->get()
                    ->map(static fn (InsumoCategoria $c): array => [
                        'id' => $c->id,
                        'nombre' => $c->nombre,
                    ])
                    ->values()
                    ->all(),
                'unidades' => UnidadMedida::query()
                    ->orderBy('tipo')
                    ->orderBy('codigo')
                    ->get()
                    ->map(static fn (UnidadMedida $u): array => [
                        'id' => $u->id,
                        'codigo' => $u->codigo,
                        'nombre' => $u->nombre,
                        'tipo' => $u->tipo->value,
                    ])
                    ->values()
                    ->all(),
                'conversiones' => ConversionGlobal::query()
                    ->orderBy('unidad_origen_id')
                    ->get()
                    ->map(static fn (ConversionGlobal $c): array => [
                        'unidad_origen_id' => $c->unidad_origen_id,
                        'unidad_destino_id' => $c->unidad_destino_id,
                        'factor' => (string) $c->factor,
                    ])
                    ->values()
                    ->all(),
                'proveedores' => Proveedor::query()
                    ->where('activo', true)
                    ->orderBy('nombre')
                    ->get()
                    ->map(static fn (Proveedor $p): array => [
                        'id' => $p->id,
                        'nombre' => $p->nombre,
                        'telefono' => $p->telefono,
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

        return response()->json([
            'data' => $payload,
            'links' => [
                'self' => route('api.v1.inventario.catalogos'),
                'insumos' => route('api.v1.inventario.insumos.index'),
            ],
        ])->withHeaders($headers);
    }
}
