<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Pos\Actions\ActualizarEstadoOperativoOrdenAction;
use App\Modules\Pos\Actions\CancelarItemOrdenAction;
use App\Modules\Pos\Actions\CancelarOrdenAction;
use App\Modules\Pos\Actions\CrearOrdenAction;
use App\Modules\Pos\Actions\DescartarVentaOfflineAction;
use App\Modules\Pos\Actions\RegistrarPagosOrdenAction;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Http\Requests\CancelarOrdenRequest;
use App\Modules\Pos\Http\Requests\CrearOrdenRequest;
use App\Modules\Pos\Http\Requests\DescartarVentaOfflineRequest;
use App\Modules\Pos\Http\Requests\RegistrarPagosOrdenRequest;
use App\Modules\Pos\Http\Resources\OrdenResource;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OrdenItemComponente;
use App\Modules\Pos\Models\OrdenItemModificador;
use App\Modules\Pos\Models\TurnoCaja;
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
            ->with(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'items.producto:id,sku', 'pagos.metodoPago', 'cancelacion.motivo', 'contactoWhatsapp', 'comprobantesPago', 'reparto.repartidor'])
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
         *     cupon_codigo?: ?string,
         *     notas?: ?string,
         *     pin_autorizacion?: ?string,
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
        $result = $action->execute($usuario, $terminalId, $validated, exigirAutorizacion: true);
        $orden = $result['orden'];

        $response = (new OrdenResource($orden))
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);

        if ($result['created']) {
            $response->header('Location', route('api.v1.pos.ordenes.show', ['orden' => $orden->id]));
        }

        return $response;
    }

    public function descartarVentaOffline(
        DescartarVentaOfflineRequest $request,
        DescartarVentaOfflineAction $action,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        // input() y no validated(): las reglas payload.* descartarían las demás claves de la venta.
        /** @var array<array-key, mixed> $payload */
        $payload = $request->input('payload');
        $clientUuid = (string) $request->validated('client_uuid');

        $action->execute(
            solicitante: $usuario,
            clientUuid: $clientUuid,
            motivo: (string) $request->validated('motivo'),
            payload: $payload,
            datosCola: [
                'created_at' => $request->filled('created_at') ? (string) $request->validated('created_at') : null,
                'total_centavos' => $request->filled('total_centavos') ? (int) $request->validated('total_centavos') : null,
                'last_error' => $request->filled('last_error') ? (string) $request->validated('last_error') : null,
            ],
            pinAutorizacion: $request->filled('pin_autorizacion') ? (string) $request->validated('pin_autorizacion') : null,
        );

        return response()->json(['data' => ['client_uuid' => $clientUuid, 'descartada' => true]]);
    }

    public function show(Request $request, Orden $orden): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.ordenes.crear')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar órdenes.');
        }

        $orden->load(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'items.producto:id,sku', 'pagos.metodoPago', 'cancelacion.motivo', 'contactoWhatsapp', 'comprobantesPago', 'reparto.repartidor']);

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

        /** @var array{estado_operativo: string, repartidor_usuario_id?: int|null} $validated */
        $validated = $request->validate([
            'estado_operativo' => ['required', 'string', 'in:en_cocina,lista,en_reparto,entregada'],
            'repartidor_usuario_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $repartidorId = isset($validated['repartidor_usuario_id']) ? (int) $validated['repartidor_usuario_id'] : null;
        $actualizada = $action->execute($usuario, $orden, $validated['estado_operativo'], $repartidorId);

        return (new OrdenResource($actualizada))->response();
    }

    public function repartoIndex(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.reparto.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar pedidos de reparto.');
        }

        $query = Orden::query()
            ->with(['estado', 'items.componentes', 'items.modificadores', 'contactoWhatsapp', 'reparto.repartidor'])
            ->whereHas('estado', static fn ($q) => $q->where('codigo', 'COBRADA'))
            ->whereHas('contactoWhatsapp', static fn ($q) => $q->where('tipo_entrega', 'DOMICILIO'))
            ->whereIn('estado_operativo', [
                Orden::OPERATIVO_EN_COCINA,
                Orden::OPERATIVO_LISTA,
                Orden::OPERATIVO_EN_REPARTO,
                Orden::OPERATIVO_ENTREGADA,
            ]);

        $turnoAbierto = TurnoCaja::query()
            ->where('estado', EstadoTurnoCaja::Abierto)
            ->orderByDesc('id')
            ->first();

        if ($turnoAbierto !== null) {
            $query->where('turno_caja_id', $turnoAbierto->id);
        } else {
            $inicioDia = now('America/Mexico_City')->startOfDay()->toIso8601String();
            $finDia = now('America/Mexico_City')->endOfDay()->toIso8601String();
            $query->whereBetween('creado_en', [$inicioDia, $finDia]);
        }

        $ordenes = $query
            ->orderByRaw("CASE estado_operativo WHEN 'lista' THEN 1 WHEN 'en_reparto' THEN 2 WHEN 'en_cocina' THEN 3 ELSE 4 END")
            ->orderByDesc('id')
            ->get();

        $puedeVerMontos = $usuario->can('pos.ordenes.crear') || $usuario->can('finanzas.ver');
        $esOperadorCaja = $usuario->can('pos.ordenes.crear');

        $ordenesVisibles = $ordenes->filter(static function (Orden $orden) use ($usuario, $esOperadorCaja): bool {
            if ($esOperadorCaja || $orden->estado_operativo !== Orden::OPERATIVO_LISTA) {
                return true;
            }

            $reparto = $orden->reparto;
            if (
                $reparto !== null
                && $reparto->sugerido_repartidor_id !== null
                && $reparto->sugerido_expira_en !== null
                && $reparto->sugerido_expira_en->isFuture()
            ) {
                return $reparto->sugerido_repartidor_id === $usuario->id;
            }

            return true;
        });

        $data = $ordenesVisibles->map(static function (Orden $orden) use ($puedeVerMontos): array {
            $contacto = $orden->contactoWhatsapp;
            $reparto = $orden->reparto;

            $item = [
                'id' => $orden->id,
                'folio' => $orden->folio,
                'estado_operativo' => $orden->estado_operativo ?: Orden::OPERATIVO_EN_COCINA,
                'cliente' => ($orden->referencia_cliente !== null && $orden->referencia_cliente !== '')
                    ? $orden->referencia_cliente
                    : ($contacto?->nombre_perfil ?: 'Cliente'),
                'telefono' => $contacto?->wa_id,
                'direccion_entrega' => $contacto?->direccion_entrega,
                'referencias_domicilio' => $contacto?->referencias_domicilio,
                'maps_url' => $contacto?->maps_url,
                'distancia_km' => $contacto?->distancia_km !== null ? (string) $contacto->distancia_km : null,
                'latitud' => $contacto?->latitud !== null ? (float) $contacto->latitud : null,
                'longitud' => $contacto?->longitud !== null ? (float) $contacto->longitud : null,
                'notas' => $orden->notas,
                'pagado' => true,
                'creado_en' => $orden->creado_en->toIso8601String(),
                'cobrado_en' => $orden->cobrado_en?->toIso8601String(),
                'productos' => $orden->items->map(static fn (OrdenItem $i): array => [
                    'id' => $i->id,
                    'nombre_snapshot' => $i->nombre_snapshot,
                    'cantidad' => $i->cantidad,
                    'notas' => $i->notas,
                    'componentes' => $i->componentes->map(static fn (OrdenItemComponente $c): array => [
                        'nombre_snapshot' => $c->nombre_snapshot,
                        'cantidad' => $c->cantidad,
                    ])->values()->all(),
                    'modificadores' => $i->modificadores->map(static fn (OrdenItemModificador $m): array => [
                        'nombre_snapshot' => $m->nombre_snapshot,
                    ])->values()->all(),
                ])->values()->all(),
                'reparto' => $reparto !== null ? [
                    'repartidor_id' => $reparto->repartidor_usuario_id,
                    'repartidor_nombre' => $reparto->relationLoaded('repartidor') ? $reparto->repartidor?->nombre : null,
                    'sugerido_repartidor_id' => $reparto->sugerido_repartidor_id,
                    'sugerido_expira_en' => $reparto->sugerido_expira_en?->toIso8601String(),
                    'tomado_en' => $reparto->tomado_en?->toIso8601String(),
                    'entregado_en' => $reparto->entregado_en?->toIso8601String(),
                    'eta_min_minutos' => $reparto->eta_min_minutos,
                    'eta_max_minutos' => $reparto->eta_max_minutos,
                    'eta_estimada_en' => $reparto->eta_estimada_en?->setTimezone('America/Mexico_City')->toIso8601String(),
                    'ruta_token' => $reparto->ruta_token,
                ] : null,
            ];

            if ($puedeVerMontos) {
                $item['total_mxn'] = (string) $orden->total_mxn;
            }

            return $item;
        })->values()->all();

        return response()->json(['data' => $data]);
    }
}
