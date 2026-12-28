<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Services\AsignarRepartidorService;
use App\Modules\Pos\Services\RepartoTrackingService;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RepartoController
{
    public function showMiEstado(Request $request, RepartoTrackingService $tracking): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.reparto.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar tu estado de reparto.');
        }

        $estado = $tracking->obtenerMiEstado($usuario);

        return response()->json([
            'data' => [
                'usuario_id' => $estado->usuario_id,
                'estado' => $estado->estado,
                'disponible_desde' => $estado->disponible_desde?->toIso8601String(),
                'ultima_entrega_en' => $estado->ultima_entrega_en?->toIso8601String(),
                'tracking_token' => $estado->tracking_token,
                'actualizado_en' => $estado->actualizado_en->toIso8601String(),
            ],
        ]);
    }

    public function miEstado(Request $request, RepartoTrackingService $tracking): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.reparto.actualizar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para actualizar tu estado de reparto.');
        }

        /** @var array{estado: string} $validated */
        $validated = $request->validate([
            'estado' => ['required', 'string', 'in:DISPONIBLE,EN_PAUSA,FUERA_TURNO'],
        ]);

        $estado = $tracking->cambiarEstado($usuario, $validated['estado']);

        return response()->json([
            'data' => [
                'usuario_id' => $estado->usuario_id,
                'estado' => $estado->estado,
                'disponible_desde' => $estado->disponible_desde?->toIso8601String(),
                'ultima_entrega_en' => $estado->ultima_entrega_en?->toIso8601String(),
                'tracking_token' => $estado->tracking_token,
                'actualizado_en' => $estado->actualizado_en->toIso8601String(),
            ],
        ]);
    }

    public function disponibles(Request $request, AsignarRepartidorService $asignar): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.ordenes.crear') && ! $usuario->can('pos.reparto.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar repartidores disponibles.');
        }

        $turnoAbierto = TurnoCaja::query()
            ->where('estado', EstadoTurnoCaja::Abierto)
            ->orderByDesc('id')
            ->first();

        $lista = array_map(static function (array $row): array {
            unset($row['usuario']);

            return $row;
        }, $asignar->listarConMetricas($turnoAbierto?->id));

        return response()->json(['data' => $lista]);
    }

    public function regenerarTokenTracking(Request $request, RepartoTrackingService $tracking): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.reparto.actualizar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para regenerar el token de rastreo.');
        }

        $estado = $tracking->regenerarTokenTracking($usuario);

        return response()->json([
            'data' => [
                'tracking_token' => $estado->tracking_token,
                'osmand_url' => url('/api/v1/reparto/osmand'),
            ],
        ]);
    }

    public function registrarUbicacion(Request $request, RepartoTrackingService $tracking): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.reparto.actualizar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para enviar ubicación.');
        }

        /** @var array{latitud: float|int|string, longitud: float|int|string, precision_m?: float|int|string|null, velocidad_mps?: float|int|string|null} $validated */
        $validated = $request->validate([
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
            'precision_m' => ['nullable', 'numeric', 'min:0'],
            'velocidad_mps' => ['nullable', 'numeric', 'min:0'],
        ]);

        $res = $tracking->registrarUbicacion(
            $usuario,
            (float) $validated['latitud'],
            (float) $validated['longitud'],
            isset($validated['precision_m']) ? (float) $validated['precision_m'] : null,
            isset($validated['velocidad_mps']) ? (float) $validated['velocidad_mps'] : null,
        );

        return response()->json(['data' => $res]);
    }

    public function osmand(Request $request, RepartoTrackingService $tracking): JsonResponse
    {
        $token = (string) ($request->input('id') ?? $request->input('token') ?? '');
        if ($token === '') {
            throw new DomainProblemException(403, 'TRACKING_TOKEN_INVALIDO', 'Token de rastreo requerido.');
        }

        /** @var array{lat: float|int|string, lon: float|int|string, speed?: float|int|string|null, accuracy?: float|int|string|null} $validated */
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
            'speed' => ['nullable', 'numeric', 'min:0'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ]);

        $res = $tracking->registrarDesdeOsmand(
            $token,
            (float) $validated['lat'],
            (float) $validated['lon'],
            isset($validated['speed']) ? (float) $validated['speed'] : null,
            isset($validated['accuracy']) ? (float) $validated['accuracy'] : null,
        );

        return response()->json(['ok' => true, 'data' => $res]);
    }

    public function rastreoPublico(string $token, RepartoTrackingService $tracking): JsonResponse
    {
        return response()->json([
            'data' => $tracking->obtenerRastreoPublico($token),
        ]);
    }
}
