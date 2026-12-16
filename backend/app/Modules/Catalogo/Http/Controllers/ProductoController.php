<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Http\Resources\ProductoResource;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use App\Support\Http\PaginationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ProductoController
{
    public function index(Request $request): JsonResponse
    {
        $this->ensureCanView($request);

        $perPage = PaginationHelper::resolvePerPage($request);

        $query = Producto::query()
            ->activos()
            ->with(['categorias:id,nombre', 'modificadores:id,nombre,precio_extra_mxn'])
            ->orderBy('nombre');

        $categoria = $request->query('categoria');
        if (is_string($categoria) && $categoria !== '') {
            $query->enCategoria($categoria);
        }

        $tipo = $request->query('tipo');
        if (is_string($tipo) && $tipo !== '') {
            $query->where('tipo', $tipo);
        }

        $busqueda = $request->query('q');
        if (is_string($busqueda) && $busqueda !== '') {
            $query->where('nombre', 'ilike', '%'.$busqueda.'%');
        }

        $paginator = $query->paginate($perPage);

        $links = [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = response()->json([
            'data' => ProductoResource::collection($paginator->items())->resolve($request),
            'links' => $links,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function show(Request $request, Producto $producto): JsonResponse
    {
        $this->ensureCanView($request);

        $producto->load([
            'categorias:id,nombre',
            'modificadores:id,nombre,precio_extra_mxn',
            'componentesCombo' => fn ($q) => $q->select('catalogo.productos.id', 'catalogo.productos.nombre'),
            'gruposCombo' => fn ($q) => $q->orderBy('orden_display')->with([
                'opciones' => fn ($oq) => $oq->select('catalogo.productos.id', 'catalogo.productos.nombre'),
            ]),
        ]);

        return response()->json([
            'data' => new ProductoResource($producto),
        ]);
    }

    private function ensureCanView(Request $request): void
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar el catálogo.');
        }
    }
}
