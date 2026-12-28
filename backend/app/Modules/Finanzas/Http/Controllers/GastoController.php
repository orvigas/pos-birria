<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Http\Controllers;

use App\Modules\Finanzas\Actions\RegistrarGastoAction;
use App\Modules\Finanzas\Http\Resources\GastoResource;
use App\Modules\Finanzas\Models\Gasto;
use App\Modules\Finanzas\Models\GastoCategoria;
use App\Modules\Finanzas\Models\GastoTipo;
use App\Modules\Finanzas\Models\Periodicidad;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use App\Support\Http\PaginationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final readonly class GastoController
{
    public function index(Request $request): JsonResponse
    {
        $this->ensurePermission($request, 'finanzas.ver');

        $perPage = PaginationHelper::resolvePerPage($request, 20);
        $query = Gasto::query()
            ->with([
                'categoria:id,nombre',
                'tipoGasto:id,nombre',
                'periodicidad:id,nombre,dias_equivalentes',
                'metodoPago:id,codigo,nombre',
                'usuario:id,nombre',
                'cajaMovimientoBridge',
            ]);

        $desde = $request->query('desde');
        if (is_string($desde) && $desde !== '') {
            $query->whereDate('fecha', '>=', $desde);
        }

        $hasta = $request->query('hasta');
        if (is_string($hasta) && $hasta !== '') {
            $query->whereDate('fecha', '<=', $hasta);
        }

        $categoriaId = $request->query('categoria_id');
        if (is_numeric($categoriaId)) {
            $query->where('categoria_id', (int) $categoriaId);
        }

        $tipoGastoId = $request->query('tipo_gasto_id');
        if (is_numeric($tipoGastoId)) {
            $query->where('tipo_gasto_id', (int) $tipoGastoId);
        }

        if ($request->has('cursor')) {
            $paginator = $query->orderByDesc('fecha')->orderByDesc('id')->cursorPaginate($perPage);
            $links = [
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ];

            $response = response()->json([
                'data' => GastoResource::collection($paginator->items())->resolve($request),
                'links' => $links,
                'meta' => [
                    'per_page' => $paginator->perPage(),
                    'next_cursor' => $paginator->nextCursor()?->encode(),
                    'prev_cursor' => $paginator->previousCursor()?->encode(),
                ],
            ])->header('Cache-Control', 'no-store');

            return PaginationHelper::appendLinkHeader($response, $links);
        }

        $totalMonto = bcadd((string) ((clone $query)->sum('monto_mxn')), '0', 2);
        $paginator = $query->orderByDesc('fecha')->orderByDesc('id')->paginate($perPage);
        $links = [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = response()->json([
            'data' => GastoResource::collection($paginator->items())->resolve($request),
            'links' => $links,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'total_monto_mxn' => $totalMonto,
            ],
        ])->header('Cache-Control', 'no-store');

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function show(Request $request, Gasto $gasto): JsonResponse
    {
        $this->ensurePermission($request, 'finanzas.ver');

        $gasto->load([
            'categoria:id,nombre',
            'tipoGasto:id,nombre',
            'periodicidad:id,nombre,dias_equivalentes',
            'metodoPago:id,codigo,nombre',
            'usuario:id,nombre',
            'cajaMovimientoBridge',
        ]);

        return response()->json([
            'data' => new GastoResource($gasto),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, RegistrarGastoAction $action): JsonResponse
    {
        $usuario = $this->ensurePermission($request, 'finanzas.gestionar');

        /** @var array{
         *   fecha: string,
         *   concepto: string,
         *   categoria_id: int,
         *   tipo_gasto_id: int,
         *   periodicidad_id: int,
         *   metodo_pago_id: int,
         *   monto_mxn: string|int|float,
         *   notas?: ?string,
         *   pagado_de_caja?: bool,
         *   turno_caja_id?: ?int
         * } $validated
         */
        $validated = $request->validate([
            'fecha' => ['required', 'date'],
            'concepto' => ['required', 'string', 'max:200'],
            'categoria_id' => ['required', 'integer', Rule::exists(GastoCategoria::class, 'id')->whereNull('eliminado_en')],
            'tipo_gasto_id' => ['required', 'integer', Rule::exists(GastoTipo::class, 'id')->whereNull('eliminado_en')],
            'periodicidad_id' => ['required', 'integer', Rule::exists(Periodicidad::class, 'id')->whereNull('eliminado_en')],
            'metodo_pago_id' => ['required', 'integer', Rule::exists(MetodoPago::class, 'id')->whereNull('eliminado_en')],
            'monto_mxn' => ['required', 'numeric', 'gt:0'],
            'notas' => ['nullable', 'string', 'max:500'],
            'pagado_de_caja' => ['sometimes', 'boolean'],
            'turno_caja_id' => ['nullable', 'integer', Rule::exists(TurnoCaja::class, 'id')],
        ]);

        $gasto = $action->execute(
            datos: [
                'fecha' => $validated['fecha'],
                'concepto' => $validated['concepto'],
                'categoria_id' => (int) $validated['categoria_id'],
                'tipo_gasto_id' => (int) $validated['tipo_gasto_id'],
                'periodicidad_id' => (int) $validated['periodicidad_id'],
                'metodo_pago_id' => (int) $validated['metodo_pago_id'],
                'monto_mxn' => (string) $validated['monto_mxn'],
                'notas' => $validated['notas'] ?? null,
            ],
            usuarioId: $usuario->id,
            pagadoDeCaja: (bool) ($validated['pagado_de_caja'] ?? false),
            turnoCajaId: isset($validated['turno_caja_id']) ? (int) $validated['turno_caja_id'] : null,
        );

        $gasto->load([
            'categoria:id,nombre',
            'tipoGasto:id,nombre',
            'periodicidad:id,nombre,dias_equivalentes',
            'metodoPago:id,codigo,nombre',
            'usuario:id,nombre',
            'cajaMovimientoBridge',
        ]);

        return response()->json(['data' => new GastoResource($gasto)], 201)
            ->header('Location', route('api.v1.finanzas.gastos.show', ['gasto' => $gasto->id]))
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, Gasto $gasto): JsonResponse
    {
        $this->ensurePermission($request, 'finanzas.gestionar');

        /** @var array{
         *   fecha?: string,
         *   concepto?: string,
         *   categoria_id?: int,
         *   tipo_gasto_id?: int,
         *   periodicidad_id?: int,
         *   metodo_pago_id?: int,
         *   monto_mxn?: string|int|float,
         *   notas?: ?string
         * } $validated
         */
        $validated = $request->validate([
            'fecha' => ['sometimes', 'date'],
            'concepto' => ['sometimes', 'string', 'max:200'],
            'categoria_id' => ['sometimes', 'integer', Rule::exists(GastoCategoria::class, 'id')->whereNull('eliminado_en')],
            'tipo_gasto_id' => ['sometimes', 'integer', Rule::exists(GastoTipo::class, 'id')->whereNull('eliminado_en')],
            'periodicidad_id' => ['sometimes', 'integer', Rule::exists(Periodicidad::class, 'id')->whereNull('eliminado_en')],
            'metodo_pago_id' => ['sometimes', 'integer', Rule::exists(MetodoPago::class, 'id')->whereNull('eliminado_en')],
            'monto_mxn' => ['sometimes', 'numeric', 'gt:0'],
            'notas' => ['nullable', 'string', 'max:500'],
        ]);

        if ($gasto->cajaMovimientoBridge()->exists()) {
            if (isset($validated['monto_mxn'])) {
                throw new DomainProblemException(
                    422,
                    'GASTO_VINCULADO_CAJA',
                    'No se puede modificar el monto de un gasto ya descontado de caja.',
                );
            }

            if (isset($validated['metodo_pago_id']) && (int) $validated['metodo_pago_id'] !== (int) $gasto->metodo_pago_id) {
                throw new DomainProblemException(
                    422,
                    'GASTO_VINCULADO_CAJA',
                    'No se puede cambiar el método de pago de un gasto vinculado a un retiro de caja.',
                );
            }
        }

        $datos = [];
        foreach (['fecha', 'concepto', 'categoria_id', 'tipo_gasto_id', 'periodicidad_id', 'metodo_pago_id'] as $field) {
            if (isset($validated[$field])) {
                $datos[$field] = $field === 'concepto' ? trim((string) $validated[$field]) : $validated[$field];
            }
        }
        if (isset($validated['monto_mxn'])) {
            $datos['monto_mxn'] = bcadd((string) $validated['monto_mxn'], '0', 2);
        }
        if (array_key_exists('notas', $validated)) {
            $datos['notas'] = $validated['notas'] !== null ? trim($validated['notas']) : null;
        }

        if ($datos !== []) {
            $gasto->update($datos);
        }

        $gasto->load([
            'categoria:id,nombre',
            'tipoGasto:id,nombre',
            'periodicidad:id,nombre,dias_equivalentes',
            'metodoPago:id,codigo,nombre',
            'usuario:id,nombre',
            'cajaMovimientoBridge',
        ]);

        return response()->json(['data' => new GastoResource($gasto)])
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, Gasto $gasto): Response
    {
        $this->ensurePermission($request, 'finanzas.gestionar');

        if ($gasto->cajaMovimientoBridge()->exists()) {
            throw new DomainProblemException(
                422,
                'GASTO_VINCULADO_CAJA',
                'No se puede eliminar un gasto vinculado a un retiro de caja.',
            );
        }

        $gasto->delete();

        return response()->noContent();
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
