<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class OrdenAlertaController
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.ordenes.crear')) {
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

        if ($turno === null) {
            $etag = 'W/"wa-none"';
            $headers = ['ETag' => $etag, 'Cache-Control' => 'private, no-cache'];
            if ($this->etagMatches($request, $etag)) {
                return response('', 304)->withHeaders($headers);
            }

            return response()->json([
                'data' => [
                    'turno_caja_id' => null,
                    'pendientes_whatsapp' => 0,
                    'pendientes_pago_whatsapp' => 0,
                    'ultimo_comprobante_id' => 0,
                    'ultimas' => [],
                ],
            ])->withHeaders($headers);
        }

        $version = PosAlertVersion::current($turno->id);
        $etag = "W/\"wa-t{$turno->id}-v{$version}\"";
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, no-cache'];

        if ($this->etagMatches($request, $etag)) {
            return response('', 304)->withHeaders($headers);
        }

        $ordenes = Orden::query()
            ->where('turno_caja_id', $turno->id)
            ->whereHas('canalVenta', static fn ($q) => $q->where('codigo', 'WHATSAPP'))
            ->whereHas('estado', static fn ($q) => $q->whereIn('codigo', ['ABIERTA', 'PENDIENTE_PAGO']))
            ->with(['estado:id,codigo,nombre'])
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'folio', 'estado_id', 'referencia_cliente', 'total_mxn', 'notas', 'creado_en']);

        $totalPendientes = Orden::query()
            ->where('turno_caja_id', $turno->id)
            ->whereHas('canalVenta', static fn ($q) => $q->where('codigo', 'WHATSAPP'))
            ->whereHas('estado', static fn ($q) => $q->whereIn('codigo', ['ABIERTA', 'PENDIENTE_PAGO']))
            ->count();

        $pendientesPago = Orden::query()
            ->where('turno_caja_id', $turno->id)
            ->whereHas('canalVenta', static fn ($q) => $q->where('codigo', 'WHATSAPP'))
            ->whereHas('estado', static fn ($q) => $q->where('codigo', 'PENDIENTE_PAGO'))
            ->count();

        $ultimoComprobanteId = (int) (OrdenComprobantePago::query()
            ->where('estado', 'pendiente')
            ->whereHas('orden', static fn ($q) => $q->where('turno_caja_id', $turno->id))
            ->max('id') ?? 0);

        return response()->json([
            'data' => [
                'turno_caja_id' => $turno->id,
                'pendientes_whatsapp' => $totalPendientes,
                'pendientes_pago_whatsapp' => $pendientesPago,
                'ultimo_comprobante_id' => $ultimoComprobanteId,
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

    private function etagMatches(Request $request, string $etag): bool
    {
        $ifNoneMatch = trim((string) $request->header('If-None-Match', ''));

        return $ifNoneMatch === $etag || $ifNoneMatch === substr($etag, 2);
    }
}
