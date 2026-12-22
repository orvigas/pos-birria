<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Http\Controllers;

use App\Modules\Finanzas\Models\GastoCategoria;
use App\Modules\Finanzas\Models\GastoTipo;
use App\Modules\Finanzas\Models\MermaMotivo;
use App\Modules\Finanzas\Models\Periodicidad;
use App\Modules\Finanzas\Support\FinanzasCacheVersion;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

final readonly class FinanzasCatalogoController
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('finanzas.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar catálogos de finanzas.');
        }

        $version = FinanzasCacheVersion::current();

        /** @var array<string, mixed> $payload */
        $payload = Cache::remember("finanzas:catalogos:v{$version}", now()->addMinutes(15), static function (): array {
            return [
                'merma_motivos' => MermaMotivo::query()
                    ->orderBy('nombre')
                    ->get()
                    ->map(static fn (MermaMotivo $m): array => [
                        'id' => $m->id,
                        'nombre' => $m->nombre,
                    ])
                    ->values()
                    ->all(),
                'gasto_categorias' => GastoCategoria::query()
                    ->orderBy('nombre')
                    ->get()
                    ->map(static fn (GastoCategoria $c): array => [
                        'id' => $c->id,
                        'nombre' => $c->nombre,
                    ])
                    ->values()
                    ->all(),
                'gasto_tipos' => GastoTipo::query()
                    ->orderBy('nombre')
                    ->get()
                    ->map(static fn (GastoTipo $t): array => [
                        'id' => $t->id,
                        'nombre' => $t->nombre,
                    ])
                    ->values()
                    ->all(),
                'periodicidades' => Periodicidad::query()
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (Periodicidad $p): array => [
                        'id' => $p->id,
                        'nombre' => $p->nombre,
                        'dias_equivalentes' => $p->dias_equivalentes,
                    ])
                    ->values()
                    ->all(),
                'metodos_pago' => MetodoPago::query()
                    ->activos()
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (MetodoPago $mp): array => [
                        'id' => $mp->id,
                        'codigo' => $mp->codigo,
                        'nombre' => $mp->nombre,
                        'es_efectivo' => $mp->es_efectivo,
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
                'self' => route('api.v1.finanzas.catalogos'),
                'mermas' => route('api.v1.finanzas.mermas.index'),
                'gastos' => route('api.v1.finanzas.gastos.index'),
            ],
        ])->withHeaders($headers);
    }
}
