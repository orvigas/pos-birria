<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Pos\Actions\AbrirTurnoCajaAction;
use App\Modules\Pos\Actions\CalcularResumenTurnoAction;
use App\Modules\Pos\Actions\CerrarTurnoCajaAction;
use App\Modules\Pos\Actions\RegistrarMovimientoCajaAction;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Pos\Http\Requests\AbrirTurnoCajaRequest;
use App\Modules\Pos\Http\Requests\CerrarTurnoCajaRequest;
use App\Modules\Pos\Http\Requests\RegistrarMovimientoCajaRequest;
use App\Modules\Pos\Http\Resources\CajaMovimientoResource;
use App\Modules\Pos\Http\Resources\TurnoCajaResource;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class TurnoCajaController
{
    public function activo(Request $request, CalcularResumenTurnoAction $calcularResumen): JsonResponse
    {
        $terminalId = $request->header('X-Terminal-ID') ?? $request->query('terminal_id');

        if (! is_string($terminalId) || ! ctype_digit($terminalId)) {
            return response()->json(['data' => null]);
        }

        $turno = TurnoCaja::query()
            ->with(['terminal', 'horario', 'usuarioApertura', 'usuarioCierre', 'movimientos.usuario'])
            ->where('terminal_id', (int) $terminalId)
            ->whereIn('estado', [EstadoTurnoCaja::Abierto->value, EstadoTurnoCaja::Bloqueado->value])
            ->first();

        if (! $turno instanceof TurnoCaja) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => new TurnoCajaResource($turno, $calcularResumen->execute($turno)),
        ]);
    }

    public function abrir(
        AbrirTurnoCajaRequest $request,
        AbrirTurnoCajaAction $action,
        CalcularResumenTurnoAction $calcularResumen,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $turno = $action->execute(
            usuario: $usuario,
            terminalId: $request->integer('terminal_id'),
            horarioId: $request->integer('horario_id'),
            fondoInicialMxn: number_format((float) $request->input('fondo_inicial_mxn'), 2, '.', ''),
            notas: $request->filled('notas') ? (string) $request->string('notas') : null,
        );

        return response()->json([
            'data' => new TurnoCajaResource($turno, $calcularResumen->execute($turno)),
        ], 201);
    }

    public function registrarMovimiento(
        RegistrarMovimientoCajaRequest $request,
        TurnoCaja $turno,
        RegistrarMovimientoCajaAction $action,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $movimiento = $action->execute(
            usuario: $usuario,
            turno: $turno,
            tipo: TipoCajaMovimiento::from((string) $request->string('tipo')),
            concepto: (string) $request->string('concepto'),
            montoMxn: number_format((float) $request->input('monto_mxn'), 2, '.', ''),
            pinAutorizacion: $request->filled('pin_autorizacion') ? (string) $request->string('pin_autorizacion') : null,
        );

        return response()->json([
            'data' => new CajaMovimientoResource($movimiento),
        ], 201);
    }

    public function cerrar(
        CerrarTurnoCajaRequest $request,
        TurnoCaja $turno,
        CerrarTurnoCajaAction $action,
        CalcularResumenTurnoAction $calcularResumen,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $cerrado = $action->execute(
            usuario: $usuario,
            turno: $turno,
            efectivoContadoCierreMxn: number_format((float) $request->input('efectivo_contado_cierre_mxn'), 2, '.', ''),
            notas: $request->filled('notas') ? (string) $request->string('notas') : null,
        );

        return response()->json([
            'data' => new TurnoCajaResource($cerrado, $calcularResumen->execute($cerrado)),
        ]);
    }
}
