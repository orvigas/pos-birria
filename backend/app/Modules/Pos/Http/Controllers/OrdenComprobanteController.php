<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Pos\Actions\RechazarPagoOrdenAction;
use App\Modules\Pos\Actions\ValidarPagoOrdenAction;
use App\Modules\Pos\Http\Resources\OrdenResource;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class OrdenComprobanteController
{
    public function show(Request $request, Orden $orden): StreamedResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.ordenes.crear') && ! $usuario->can('pos.ordenes.cobrar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para ver comprobantes.');
        }

        /** @var ?OrdenComprobantePago $comprobante */
        $comprobante = OrdenComprobantePago::query()
            ->where('orden_id', $orden->id)
            ->orderByDesc('id')
            ->first();

        if ($comprobante === null || ! Storage::disk($comprobante->disco)->exists($comprobante->ruta)) {
            throw new DomainProblemException(404, 'COMPROBANTE_NO_ENCONTRADO', 'No hay comprobante disponible para esta orden.');
        }

        return Storage::disk($comprobante->disco)->response(
            $comprobante->ruta,
            null,
            [
                'Content-Type' => $comprobante->mime_type,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function validar(Request $request, Orden $orden, ValidarPagoOrdenAction $action): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        /** @var array{clave_rastreo?: ?string, tiempo_estimado_min?: ?int} $validated */
        $validated = $request->validate([
            'clave_rastreo' => ['nullable', 'string', 'max:100'],
            'tiempo_estimado_min' => ['nullable', 'integer', 'min:5', 'max:120'],
        ]);

        $actualizada = $action->execute(
            $usuario,
            $orden,
            $validated['clave_rastreo'] ?? null,
            $validated['tiempo_estimado_min'] ?? null,
        );

        return (new OrdenResource($actualizada))->response();
    }

    public function rechazar(Request $request, Orden $orden, RechazarPagoOrdenAction $action): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        /** @var array{motivo_rechazo: string, cancelar_orden?: bool} $validated */
        $validated = $request->validate([
            'motivo_rechazo' => ['required', 'string', 'max:250'],
            'cancelar_orden' => ['sometimes', 'boolean'],
        ]);

        $actualizada = $action->execute(
            $usuario,
            $orden,
            $validated['motivo_rechazo'],
            (bool) ($validated['cancelar_orden'] ?? false),
        );

        return (new OrdenResource($actualizada))->response();
    }
}
