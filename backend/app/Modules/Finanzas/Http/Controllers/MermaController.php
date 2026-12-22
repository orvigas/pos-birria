<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Http\Controllers;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Finanzas\Actions\RegistrarMermaAction;
use App\Modules\Finanzas\Http\Resources\MermaResource;
use App\Modules\Finanzas\Models\Merma;
use App\Modules\Finanzas\Models\MermaMotivo;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\UnidadMedida;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use App\Support\Http\PaginationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class MermaController
{
    public function index(Request $request): JsonResponse
    {
        $this->ensurePermission($request, 'finanzas.ver');

        $perPage = PaginationHelper::resolvePerPage($request, 20);
        $query = Merma::query()
            ->with([
                'motivo:id,nombre',
                'usuario:id,nombre',
                'insumoDetalle.insumo:id,nombre',
                'insumoDetalle.unidad:id,codigo',
                'productoDetalle.producto:id,nombre',
            ]);

        $desde = $request->query('desde');
        if (is_string($desde) && $desde !== '') {
            $query->whereDate('creado_en', '>=', $desde);
        }

        $hasta = $request->query('hasta');
        if (is_string($hasta) && $hasta !== '') {
            $query->whereDate('creado_en', '<=', $hasta);
        }

        $motivoId = $request->query('motivo_id');
        if (is_numeric($motivoId)) {
            $query->where('motivo_id', (int) $motivoId);
        }

        if ($request->has('cursor')) {
            $paginator = $query->orderByDesc('creado_en')->orderByDesc('id')->cursorPaginate($perPage);
            $links = [
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ];

            $response = response()->json([
                'data' => MermaResource::collection($paginator->items())->resolve($request),
                'links' => $links,
                'meta' => [
                    'per_page' => $paginator->perPage(),
                    'next_cursor' => $paginator->nextCursor()?->encode(),
                    'prev_cursor' => $paginator->previousCursor()?->encode(),
                ],
            ])->header('Cache-Control', 'no-store');

            return PaginationHelper::appendLinkHeader($response, $links);
        }

        $totalCosto = bcadd((string) ((clone $query)->sum('costo_total_mxn')), '0', 2);
        $paginator = $query->orderByDesc('creado_en')->orderByDesc('id')->paginate($perPage);
        $links = [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = response()->json([
            'data' => MermaResource::collection($paginator->items())->resolve($request),
            'links' => $links,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'total_costo_mxn' => $totalCosto,
            ],
        ])->header('Cache-Control', 'no-store');

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function show(Request $request, Merma $merma): JsonResponse
    {
        $this->ensurePermission($request, 'finanzas.ver');

        $merma->load([
            'motivo:id,nombre',
            'usuario:id,nombre',
            'insumoDetalle.insumo:id,nombre',
            'insumoDetalle.unidad:id,codigo',
            'productoDetalle.producto:id,nombre',
        ]);

        return response()->json([
            'data' => new MermaResource($merma),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, RegistrarMermaAction $action): JsonResponse
    {
        $usuario = $this->ensurePermission($request, 'finanzas.gestionar');

        /** @var array{
         *   tipo_origen: string,
         *   motivo_id: int,
         *   turno_caja_id?: ?int,
         *   notas?: ?string,
         *   insumo_id?: ?int,
         *   unidad_id?: ?int,
         *   producto_id?: ?int,
         *   cantidad: string|int|float
         * } $validated
         */
        $validated = $request->validate([
            'tipo_origen' => ['required', Rule::in(['insumo', 'producto'])],
            'motivo_id' => ['required', 'integer', Rule::exists(MermaMotivo::class, 'id')->whereNull('eliminado_en')],
            'turno_caja_id' => ['nullable', 'integer', Rule::exists(TurnoCaja::class, 'id')],
            'notas' => ['nullable', 'string', 'max:500'],
            'insumo_id' => ['required_if:tipo_origen,insumo', 'nullable', 'integer', Rule::exists(Insumo::class, 'id')->whereNull('eliminado_en')],
            'unidad_id' => ['nullable', 'integer', Rule::exists(UnidadMedida::class, 'id')->whereNull('eliminado_en')],
            'producto_id' => ['required_if:tipo_origen,producto', 'nullable', 'integer', Rule::exists(Producto::class, 'id')->whereNull('eliminado_en')],
            'cantidad' => ['required', 'numeric', 'gt:0'],
        ]);

        $turnoCajaId = isset($validated['turno_caja_id']) ? (int) $validated['turno_caja_id'] : null;
        $notas = isset($validated['notas']) ? trim($validated['notas']) : null;

        if ($validated['tipo_origen'] === 'insumo') {
            /** @var Insumo $insumo */
            $insumo = Insumo::query()->findOrFail((int) $validated['insumo_id']);
            $unidadId = isset($validated['unidad_id']) ? (int) $validated['unidad_id'] : $insumo->unidad_base_id;

            $merma = $action->registrarMermaInsumo(
                insumo: $insumo,
                motivoId: (int) $validated['motivo_id'],
                cantidadCapturada: (string) $validated['cantidad'],
                unidadId: $unidadId,
                usuarioId: $usuario->id,
                turnoCajaId: $turnoCajaId,
                notas: $notas,
            );
        } else {
            /** @var Producto $producto */
            $producto = Producto::query()->findOrFail((int) $validated['producto_id']);

            $merma = $action->registrarMermaProducto(
                producto: $producto,
                motivoId: (int) $validated['motivo_id'],
                cantidad: (int) round((float) $validated['cantidad']),
                usuarioId: $usuario->id,
                turnoCajaId: $turnoCajaId,
                notas: $notas,
            );
        }

        $merma->load([
            'motivo:id,nombre',
            'usuario:id,nombre',
            'insumoDetalle.insumo:id,nombre',
            'insumoDetalle.unidad:id,codigo',
            'productoDetalle.producto:id,nombre',
        ]);

        return response()->json(['data' => new MermaResource($merma)], 201)
            ->header('Location', route('api.v1.finanzas.mermas.show', ['merma' => $merma->id]))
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
