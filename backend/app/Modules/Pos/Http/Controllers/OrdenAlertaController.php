<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\Orden;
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
            ->whereHas('estado', static fn ($q) => $q->where('codigo', 'ABIERTA'))
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'folio', 'referencia_cliente', 'total_mxn', 'notas', 'creado_en']);

        $totalPendientes = Orden::query()
            ->where('turno_caja_id', $turno->id)
            ->whereHas('canalVenta', static fn ($q) => $q->where('codigo', 'WHATSAPP'))
            ->whereHas('estado', static fn ($q) => $q->where('codigo', 'ABIERTA'))
            ->count();

        return response()->json([
            'data' => [
                'turno_caja_id' => $turno->id,
                'pendientes_whatsapp' => $totalPendientes,
                'ultimas' => $ordenes->map(static fn (Orden $o): array => [
                    'id' => $o->id,
                    'folio' => $o->folio,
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
