<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Pos\Actions\ActualizarEstadoOperativoOrdenAction;
use App\Modules\Pos\Actions\CancelarItemOrdenAction;
use App\Modules\Pos\Actions\CancelarOrdenAction;
use App\Modules\Pos\Actions\CrearOrdenAction;
use App\Modules\Pos\Actions\RegistrarPagosOrdenAction;
use App\Modules\Pos\Http\Requests\CancelarOrdenRequest;
use App\Modules\Pos\Http\Requests\CrearOrdenRequest;
use App\Modules\Pos\Http\Requests\RegistrarPagosOrdenRequest;
use App\Modules\Pos\Http\Resources\OrdenResource;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use App\Support\Http\PaginationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrdenController
{
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.ordenes.crear')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar órdenes.');
        }

        $query = Orden::query()
            ->with(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'pagos.metodoPago', 'cancelacion.motivo', 'contactoWhatsapp', 'comprobantesPago'])
            ->orderByDesc('creado_en')
            ->orderByDesc('id');

        if ($request->filled('turno_caja_id')) {
            $query->where('turno_caja_id', (int) $request->query('turno_caja_id'));
        }

        if ($request->filled('canal_venta_id')) {
            $query->where('canal_venta_id', (int) $request->query('canal_venta_id'));
        }

        if ($request->filled('estado')) {
            $estadoCodigo = strtoupper(trim((string) $request->query('estado')));
            $query->whereHas('estado', static fn ($q) => $q->where('codigo', $estadoCodigo));
        }

        $perPage = PaginationHelper::resolvePerPage($request);
        $paginator = $query->paginate($perPage)->withQueryString();

        $links = [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = OrdenResource::collection($paginator)->response();

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function store(CrearOrdenRequest $request, CrearOrdenAction $action): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $terminalHeader = $request->header('X-Terminal-ID');
        $terminalId = is_numeric($terminalHeader) ? (int) $terminalHeader : 0;

        if ($terminalId <= 0) {
            throw new DomainProblemException(422, 'TERMINAL_REQUERIDA', 'El encabezado X-Terminal-ID es obligatorio.');
        }

        /** @var array{
         *     client_uuid: string,
         *     canal_venta_id: int,
         *     mesa_id?: ?int,
         *     referencia_cliente?: ?string,
         *     descuento_mxn?: ?string,
         *     notas?: ?string,
         *     items: list<array{
         *         producto_id: int,
         *         menu_id?: ?int,
         *         cantidad: int,
         *         nombre_custom?: ?string,
         *         precio_unitario_custom_mxn?: ?string,
         *         modificador_ids?: list<int>,
         *         opciones_combo?: list<array{grupo_id: int, producto_id: int}>,
         *         notas?: ?string
         *     }>,
         *     pagos?: list<array{metodo_pago_id: int, monto_mxn: string, monto_recibido_mxn?: ?string, propina_mxn?: ?string, referencia?: ?string}>
         * } $validated
         */
        $validated = $request->validated();
        $result = $action->execute($usuario, $terminalId, $validated);
        $orden = $result['orden'];

        $response = (new OrdenResource($orden))
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);

        if ($result['created']) {
            $response->header('Location', route('api.v1.pos.ordenes.show', ['orden' => $orden->id]));
        }

        return $response;
    }

    public function show(Request $request, Orden $orden): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.ordenes.crear')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar órdenes.');
        }

        $orden->load(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'pagos.metodoPago', 'cancelacion.motivo', 'contactoWhatsapp', 'comprobantesPago']);

        return (new OrdenResource($orden))->response();
    }

    public function registrarPagos(
        RegistrarPagosOrdenRequest $request,
        Orden $orden,
        RegistrarPagosOrdenAction $action,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        /** @var list<array{metodo_pago_id: int, monto_mxn: string, monto_recibido_mxn?: ?string, propina_mxn?: ?string, referencia?: ?string}> $pagos */
        $pagos = $request->validated('pagos');

        $actualizada = $action->execute($usuario, $orden, $pagos);

        return (new OrdenResource($actualizada))->response();
    }

    public function cancelarOrden(
        CancelarOrdenRequest $request,
        Orden $orden,
        CancelarOrdenAction $action,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $actualizada = $action->execute(
            solicitante: $usuario,
            orden: $orden,
            motivoId: (int) $request->validated('motivo_id'),
            pinAutorizacion: (string) $request->validated('pin_autorizacion'),
            reingresaStock: $request->has('reingresa_stock') ? $request->boolean('reingresa_stock') : null,
            detalle: $request->filled('detalle') ? (string) $request->validated('detalle') : null,
        );

        return (new OrdenResource($actualizada))->response();
    }

    public function cancelarItem(
        CancelarOrdenRequest $request,
        Orden $orden,
        OrdenItem $item,
        CancelarItemOrdenAction $action,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $actualizada = $action->execute(
            solicitante: $usuario,
            orden: $orden,
            item: $item,
            motivoId: (int) $request->validated('motivo_id'),
            pinAutorizacion: (string) $request->validated('pin_autorizacion'),
            reingresaStock: $request->has('reingresa_stock') ? $request->boolean('reingresa_stock') : null,
            detalle: $request->filled('detalle') ? (string) $request->validated('detalle') : null,
        );

        return (new OrdenResource($actualizada))->response();
    }

    public function actualizarEstadoOperativo(
        Request $request,
        Orden $orden,
        ActualizarEstadoOperativoOrdenAction $action,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        /** @var array{estado_operativo: string} $validated */
        $validated = $request->validate([
            'estado_operativo' => ['required', 'string', 'in:en_cocina,lista,en_reparto,entregada'],
        ]);

        $actualizada = $action->execute($usuario, $orden, $validated['estado_operativo']);

        return (new OrdenResource($actualizada))->response();
    }
}
