<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Http\Controllers;

use App\Modules\Inventario\Actions\RegistrarEntradaCompraAction;
use App\Modules\Inventario\Actions\RegistrarMovimientoInventarioAction;
use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Inventario\Http\Resources\InsumoResource;
use App\Modules\Inventario\Http\Resources\MovimientoInventarioResource;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\InsumoCategoria;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Proveedor;
use App\Modules\Inventario\Models\SaldoInventario;
use App\Modules\Inventario\Models\UnidadMedida;
use App\Modules\Inventario\Support\InventarioCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use App\Support\Http\PaginationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final readonly class InsumoController
{
    public function index(Request $request): JsonResponse
    {
        $this->ensurePermission($request, 'inventario.ver');

        $perPage = PaginationHelper::resolvePerPage($request);

        $query = Insumo::query()
            ->select('inventario.insumos.*')
            ->with(['categoria:id,nombre', 'unidadBase:id,codigo,nombre,tipo', 'saldo'])
            ->where('inventario.insumos.activo', true);

        $categoriaId = $request->query('categoria_id');
        if (is_numeric($categoriaId)) {
            $query->where('inventario.insumos.categoria_id', (int) $categoriaId);
        }

        $q = $request->query('q');
        if (is_string($q) && trim($q) !== '') {
            $query->where('inventario.insumos.nombre', 'ilike', '%'.trim($q).'%');
        }

        if ($request->boolean('solo_stock_bajo')) {
            $query->leftJoin('inventario.saldos as s', 's.insumo_id', '=', 'inventario.insumos.id')
                ->whereRaw('COALESCE(s.cantidad_actual, 0) <= inventario.insumos.stock_minimo');
        }

        if ($request->has('cursor')) {
            $paginator = $query
                ->orderBy('inventario.insumos.nombre')
                ->orderBy('inventario.insumos.id')
                ->cursorPaginate($perPage);

            $links = [
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ];

            $response = response()->json([
                'data' => InsumoResource::collection($paginator->items())->resolve($request),
                'links' => $links,
                'meta' => [
                    'per_page' => $paginator->perPage(),
                    'next_cursor' => $paginator->nextCursor()?->encode(),
                    'prev_cursor' => $paginator->previousCursor()?->encode(),
                ],
            ])->header('Cache-Control', 'no-store');

            return PaginationHelper::appendLinkHeader($response, $links);
        }

        $paginator = $query
            ->orderBy('inventario.insumos.nombre')
            ->orderBy('inventario.insumos.id')
            ->paginate($perPage);

        $links = [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = response()->json([
            'data' => InsumoResource::collection($paginator->items())->resolve($request),
            'links' => $links,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ])->header('Cache-Control', 'no-store');

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function show(Request $request, Insumo $insumo): JsonResponse
    {
        $this->ensurePermission($request, 'inventario.ver');
        $insumo->load(['categoria:id,nombre', 'unidadBase:id,codigo,nombre,tipo', 'saldo']);

        return response()->json([
            'data' => new InsumoResource($insumo),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensurePermission($request, 'inventario.gestionar');

        /** @var array{
         *   categoria_id: int,
         *   unidad_base_id: int,
         *   nombre: string,
         *   porcentaje_merma_estandar?: string|int|float,
         *   costo_unitario_promedio_mxn?: string|int|float,
         *   stock_minimo?: string|int|float
         * } $validated
         */
        $validated = $request->validate([
            'categoria_id' => ['required', 'integer', Rule::exists(InsumoCategoria::class, 'id')->whereNull('eliminado_en')],
            'unidad_base_id' => ['required', 'integer', Rule::exists(UnidadMedida::class, 'id')->whereNull('eliminado_en')],
            'nombre' => [
                'required',
                'string',
                'max:150',
                Rule::unique(Insumo::class, 'nombre')->whereNull('eliminado_en'),
            ],
            'porcentaje_merma_estandar' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'costo_unitario_promedio_mxn' => ['nullable', 'numeric', 'min:0'],
            'stock_minimo' => ['nullable', 'numeric', 'min:0'],
        ]);

        $insumo = DB::transaction(static function () use ($validated): Insumo {
            $nuevo = Insumo::query()->create([
                'categoria_id' => $validated['categoria_id'],
                'unidad_base_id' => $validated['unidad_base_id'],
                'nombre' => trim($validated['nombre']),
                'porcentaje_merma_estandar' => bcadd((string) ($validated['porcentaje_merma_estandar'] ?? '0'), '0', 2),
                'costo_unitario_promedio_mxn' => bcadd((string) ($validated['costo_unitario_promedio_mxn'] ?? '0'), '0', 4),
                'stock_minimo' => bcadd((string) ($validated['stock_minimo'] ?? '0'), '0', 4),
                'activo' => true,
            ]);

            SaldoInventario::query()->create([
                'insumo_id' => $nuevo->id,
                'cantidad_actual' => '0.0000',
            ]);

            return $nuevo;
        });

        InventarioCacheVersion::bump();
        $insumo->load(['categoria:id,nombre', 'unidadBase:id,codigo,nombre,tipo', 'saldo']);

        return response()->json(['data' => new InsumoResource($insumo)], 201)
            ->header('Location', route('api.v1.inventario.insumos.show', ['insumo' => $insumo->id]))
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, Insumo $insumo): JsonResponse
    {
        $this->ensurePermission($request, 'inventario.gestionar');

        /** @var array{
         *   categoria_id?: int,
         *   unidad_base_id?: int,
         *   nombre?: string,
         *   porcentaje_merma_estandar?: string|int|float,
         *   costo_unitario_promedio_mxn?: string|int|float,
         *   stock_minimo?: string|int|float,
         *   activo?: bool
         * } $validated
         */
        $validated = $request->validate([
            'categoria_id' => ['sometimes', 'integer', Rule::exists(InsumoCategoria::class, 'id')->whereNull('eliminado_en')],
            'unidad_base_id' => ['sometimes', 'integer', Rule::exists(UnidadMedida::class, 'id')->whereNull('eliminado_en')],
            'nombre' => [
                'sometimes',
                'string',
                'max:150',
                Rule::unique(Insumo::class, 'nombre')->whereNull('eliminado_en')->ignore($insumo->id),
            ],
            'porcentaje_merma_estandar' => ['sometimes', 'numeric', 'min:0', 'max:99.99'],
            'costo_unitario_promedio_mxn' => ['sometimes', 'numeric', 'min:0'],
            'stock_minimo' => ['sometimes', 'numeric', 'min:0'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        $datos = [];
        if (isset($validated['categoria_id'])) {
            $datos['categoria_id'] = $validated['categoria_id'];
        }
        if (isset($validated['unidad_base_id'])) {
            $datos['unidad_base_id'] = $validated['unidad_base_id'];
        }
        if (isset($validated['nombre'])) {
            $datos['nombre'] = trim($validated['nombre']);
        }
        if (isset($validated['porcentaje_merma_estandar'])) {
            $datos['porcentaje_merma_estandar'] = bcadd((string) $validated['porcentaje_merma_estandar'], '0', 2);
        }
        if (isset($validated['costo_unitario_promedio_mxn'])) {
            $datos['costo_unitario_promedio_mxn'] = bcadd((string) $validated['costo_unitario_promedio_mxn'], '0', 4);
        }
        if (isset($validated['stock_minimo'])) {
            $datos['stock_minimo'] = bcadd((string) $validated['stock_minimo'], '0', 4);
        }
        if (array_key_exists('activo', $validated)) {
            $datos['activo'] = $validated['activo'];
        }

        if ($datos !== []) {
            $insumo->update($datos);
        }

        InventarioCacheVersion::bump();
        $insumo->load(['categoria:id,nombre', 'unidadBase:id,codigo,nombre,tipo', 'saldo']);

        return response()->json(['data' => new InsumoResource($insumo)])
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, Insumo $insumo): Response
    {
        $this->ensurePermission($request, 'inventario.gestionar');

        $insumo->delete();
        InventarioCacheVersion::bump();

        return response()->noContent();
    }

    public function movimientosIndex(Request $request, Insumo $insumo): JsonResponse
    {
        $this->ensurePermission($request, 'inventario.ver');

        $perPage = PaginationHelper::resolvePerPage($request, 20);
        $query = MovimientoInventario::query()
            ->where('insumo_id', $insumo->id)
            ->with(['usuario:id,nombre']);

        if ($request->has('cursor')) {
            $paginator = $query->orderByDesc('creado_en')->orderByDesc('id')->cursorPaginate($perPage);
            $links = [
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ];

            $response = response()->json([
                'data' => MovimientoInventarioResource::collection($paginator->items())->resolve($request),
                'links' => $links,
                'meta' => [
                    'per_page' => $paginator->perPage(),
                    'next_cursor' => $paginator->nextCursor()?->encode(),
                    'prev_cursor' => $paginator->previousCursor()?->encode(),
                ],
            ])->header('Cache-Control', 'no-store');

            return PaginationHelper::appendLinkHeader($response, $links);
        }

        $paginator = $query->orderByDesc('creado_en')->orderByDesc('id')->paginate($perPage);
        $links = [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = response()->json([
            'data' => MovimientoInventarioResource::collection($paginator->items())->resolve($request),
            'links' => $links,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ])->header('Cache-Control', 'no-store');

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function registrarMovimiento(
        Request $request,
        Insumo $insumo,
        RegistrarEntradaCompraAction $registrarCompra,
        RegistrarMovimientoInventarioAction $registrarMovimiento,
    ): JsonResponse {
        $usuario = $this->ensurePermission($request, 'inventario.gestionar');

        /** @var array{
         *   tipo: string,
         *   cantidad: string|int|float,
         *   unidad_id?: ?int,
         *   costo_unitario_mxn?: string|int|float|null,
         *   proveedor_id?: ?int,
         *   notas?: ?string
         * } $validated
         */
        $validated = $request->validate([
            'tipo' => ['required', Rule::in([TipoMovimientoInventario::EntradaCompra->value, TipoMovimientoInventario::Ajuste->value])],
            'cantidad' => ['required', 'numeric'],
            'unidad_id' => ['nullable', 'integer', Rule::exists(UnidadMedida::class, 'id')->whereNull('eliminado_en')],
            'costo_unitario_mxn' => ['nullable', 'numeric', 'min:0'],
            'proveedor_id' => ['nullable', 'integer', Rule::exists(Proveedor::class, 'id')->whereNull('eliminado_en')],
            'notas' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validated['tipo'] === TipoMovimientoInventario::EntradaCompra->value) {
            if (! isset($validated['costo_unitario_mxn'])) {
                throw new DomainProblemException(422, 'COSTO_REQUERIDO', 'El costo unitario es obligatorio en una entrada por compra.');
            }

            $movimiento = $registrarCompra->execute(
                insumo: $insumo,
                cantidadCapturada: (string) $validated['cantidad'],
                costoUnitarioCapturadoMxn: (string) $validated['costo_unitario_mxn'],
                unidadId: isset($validated['unidad_id']) ? (int) $validated['unidad_id'] : null,
                proveedorId: isset($validated['proveedor_id']) ? (int) $validated['proveedor_id'] : null,
                usuarioId: $usuario->id,
                notas: isset($validated['notas']) ? trim($validated['notas']) : null,
            );
        } else {
            $notas = isset($validated['notas']) ? trim($validated['notas']) : '';
            if ($notas === '') {
                throw new DomainProblemException(422, 'MOTIVO_AJUSTE_REQUERIDO', 'Debes indicar el motivo en las notas para registrar un ajuste manual.');
            }

            /** @var numeric-string $costoActual */
            $costoActual = (string) $insumo->costo_unitario_promedio_mxn;

            $movimiento = $registrarMovimiento->execute(
                insumo: $insumo,
                tipo: TipoMovimientoInventario::Ajuste,
                cantidad: (string) $validated['cantidad'],
                costoUnitarioMxn: $costoActual,
                usuarioId: $usuario->id,
                notas: $notas,
            );
        }

        $movimiento->load('usuario:id,nombre');
        $insumo->refresh()->load(['categoria:id,nombre', 'unidadBase:id,codigo,nombre,tipo', 'saldo']);

        return response()->json([
            'data' => new MovimientoInventarioResource($movimiento),
            'meta' => [
                'insumo' => (new InsumoResource($insumo))->resolve($request),
            ],
        ], 201)
            ->header('Location', route('api.v1.inventario.insumos.movimientos.index', ['insumo' => $insumo->id]))
            ->header('Cache-Control', 'no-store');
    }

    private function ensurePermission(Request $request, string $permission): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can($permission)) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', "No tienes el permiso {$permission}.");
        }

        return $usuario;
    }
}
