<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Catalogo\Services\ResolverMenuVigenteService;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Models\WhatsappConversacion;
use App\Modules\WhatsApp\Models\WhatsappMensaje;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class OrdenAlertaController
{
    public function __construct(
        private ResolverMenuVigenteService $menuVigente,
    ) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.ordenes.crear') && ! $usuario->can('whatsapp.handoff.atender')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar alertas de órdenes.');
        }

        $terminalHeader = $request->header('X-Terminal-ID');
        $terminalId = is_numeric($terminalHeader) ? (int) $terminalHeader : 0;

        $turnoQuery = TurnoCaja::query()->where('estado', EstadoTurnoCaja::Abierto);
        if ($terminalId > 0) {
            $turnoQuery->where('terminal_id', $terminalId);
        }

        /** @var ?TurnoCaja $turno */
        $turno = $turnoQuery->orderByDesc('id')->first();
        $handoffVersion = PosAlertVersion::currentHandoff();
        $catalogoVersion = CatalogoCacheVersion::current();
        $resueltoMenu = $this->menuVigente->resolver();
        $menuVigenteIds = $resueltoMenu['menu_ids'];
        $menuKey = implode(',', $menuVigenteIds);
        $turnoHorarioId = $turno?->horario_id;

        if ($turno === null) {
            $etag = "W/\"wa-none-h{$handoffVersion}-c{$catalogoVersion}-m{$menuKey}-th0-cv0\"";
            $headers = ['ETag' => $etag, 'Cache-Control' => 'private, no-cache'];
            if ($this->etagMatches($request, $etag)) {
                return response('', 304)->withHeaders($headers);
            }

            $handoffStats = $this->handoffAlertStats();

            return response()->json([
                'data' => [
                    'turno_caja_id' => null,
                    'turno_horario_id' => null,
                    'catalogo_version' => $catalogoVersion,
                    'caja_version' => 0,
                    'menu_vigente_ids' => $menuVigenteIds,
                    'pendientes_whatsapp' => 0,
                    'pendientes_pago_whatsapp' => 0,
                    'esperando_comprobante_whatsapp' => 0,
                    'ultimo_comprobante_id' => 0,
                    'handoffs_pendientes' => $handoffStats['handoffs_pendientes'],
                    'handoffs_urgentes' => $handoffStats['handoffs_urgentes'],
                    'ultimo_handoff_mensaje_id' => $handoffStats['ultimo_handoff_mensaje_id'],
                    'ultimas' => [],
                ],
            ])->withHeaders($headers);
        }

        $version = PosAlertVersion::current($turno->id);
        $cajaVersion = PosAlertVersion::currentCaja($turno->id);
        $etag = "W/\"wa-t{$turno->id}-v{$version}-h{$handoffVersion}-c{$catalogoVersion}-m{$menuKey}-th{$turnoHorarioId}-cv{$cajaVersion}\"";
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, no-cache'];

        if ($this->etagMatches($request, $etag)) {
            return response('', 304)->withHeaders($headers);
        }

        $accionablesQuery = Orden::query()
            ->where('turno_caja_id', $turno->id)
            ->whereHas('canalVenta', static fn ($q) => $q->where('codigo', 'WHATSAPP'))
            ->where(static function ($q): void {
                $q->whereHas('estado', static fn ($eq) => $eq->where('codigo', 'ABIERTA'))
                    ->orWhere(static function ($pq): void {
                        $pq->whereHas('estado', static fn ($eq) => $eq->where('codigo', 'PENDIENTE_PAGO'))
                            ->whereHas('comprobantesPago', static fn ($cq) => $cq->where('estado', 'pendiente'));
                    });
            });

        $ordenes = (clone $accionablesQuery)
            ->with(['estado:id,codigo,nombre'])
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'folio', 'estado_id', 'referencia_cliente', 'total_mxn', 'notas', 'creado_en']);

        $totalPendientes = (clone $accionablesQuery)->count();

        $pendientesPago = Orden::query()
            ->where('turno_caja_id', $turno->id)
            ->whereHas('canalVenta', static fn ($q) => $q->where('codigo', 'WHATSAPP'))
            ->whereHas('estado', static fn ($q) => $q->where('codigo', 'PENDIENTE_PAGO'))
            ->whereHas('comprobantesPago', static fn ($q) => $q->where('estado', 'pendiente'))
            ->count();

        $esperandoComprobante = Orden::query()
            ->where('turno_caja_id', $turno->id)
            ->whereHas('canalVenta', static fn ($q) => $q->where('codigo', 'WHATSAPP'))
            ->whereHas('estado', static fn ($q) => $q->where('codigo', 'PENDIENTE_PAGO'))
            ->whereDoesntHave('comprobantesPago', static fn ($q) => $q->where('estado', 'pendiente'))
            ->count();

        $ultimoComprobanteId = (int) (OrdenComprobantePago::query()
            ->where('estado', 'pendiente')
            ->whereHas('orden', static fn ($q) => $q->where('turno_caja_id', $turno->id))
            ->max('id') ?? 0);

        $handoffStats = $this->handoffAlertStats();

        return response()->json([
            'data' => [
                'turno_caja_id' => $turno->id,
                'turno_horario_id' => $turnoHorarioId,
                'catalogo_version' => $catalogoVersion,
                'caja_version' => $cajaVersion,
                'menu_vigente_ids' => $menuVigenteIds,
                'pendientes_whatsapp' => $totalPendientes,
                'pendientes_pago_whatsapp' => $pendientesPago,
                'esperando_comprobante_whatsapp' => $esperandoComprobante,
                'ultimo_comprobante_id' => $ultimoComprobanteId,
                'handoffs_pendientes' => $handoffStats['handoffs_pendientes'],
                'handoffs_urgentes' => $handoffStats['handoffs_urgentes'],
                'ultimo_handoff_mensaje_id' => $handoffStats['ultimo_handoff_mensaje_id'],
                'ultimas' => $ordenes->map(static fn (Orden $o): array => [
                    'id' => $o->id,
                    'folio' => $o->folio,
                    'estado_codigo' => $o->estado->codigo,
                    'referencia_cliente' => $o->referencia_cliente,
                    'total_mxn' => (string) $o->total_mxn,
                    'notas' => $o->notas,
                    'creado_en' => $o->creado_en->toIso8601String(),
                ])->values()->all(),
            ],
        ])->withHeaders($headers);
    }

    /**
     * @return array{handoffs_pendientes: int, handoffs_urgentes: int, ultimo_handoff_mensaje_id: int}
     */
    private function handoffAlertStats(): array
    {
        $estadosActivos = [
            WhatsappConversacion::ESTADO_ABIERTA,
            WhatsappConversacion::ESTADO_EN_ATENCION,
        ];

        $pendientes = WhatsappConversacion::query()
            ->whereIn('estado', $estadosActivos)
            ->count();

        $urgentes = WhatsappConversacion::query()
            ->whereIn('estado', $estadosActivos)
            ->where('prioridad', WhatsappConversacion::PRIORIDAD_URGENTE)
            ->count();

        $ultimoMensajeId = (int) (WhatsappMensaje::query()
            ->where('direccion', WhatsappMensaje::DIRECCION_ENTRANTE)
            ->whereHas('conversacion', static fn ($q) => $q->whereIn('estado', $estadosActivos))
            ->max('id') ?? 0);

        return [
            'handoffs_pendientes' => $pendientes,
            'handoffs_urgentes' => $urgentes,
            'ultimo_handoff_mensaje_id' => $ultimoMensajeId,
        ];
    }

    private function etagMatches(Request $request, string $etag): bool
    {
        $ifNoneMatch = trim((string) $request->header('If-None-Match', ''));

        return $ifNoneMatch === $etag || $ifNoneMatch === substr($etag, 2);
    }
}
