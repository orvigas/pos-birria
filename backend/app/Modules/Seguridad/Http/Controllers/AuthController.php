<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Http\Controllers;

use App\Modules\Pos\Actions\CalcularResumenTurnoAction;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Http\Resources\TurnoCajaResource;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Actions\LoginUsuarioAction;
use App\Modules\Seguridad\Actions\LogoutUsuarioAction;
use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Http\Requests\LoginRequest;
use App\Modules\Seguridad\Http\Requests\VerificarPinRequest;
use App\Modules\Seguridad\Http\Resources\TerminalResource;
use App\Modules\Seguridad\Http\Resources\UsuarioResource;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class AuthController
{
    public function login(LoginRequest $request, LoginUsuarioAction $action): JsonResponse
    {
        $resultado = $action->execute(
            email: (string) $request->string('email'),
            password: (string) $request->string('password'),
            terminalCodigo: (string) $request->string('terminal_codigo'),
        );

        return response()->json([
            'data' => [
                'token' => $resultado['token'],
                'usuario' => new UsuarioResource($resultado['usuario']),
                'terminal' => new TerminalResource($resultado['terminal']),
            ],
        ]);
    }

    public function me(Request $request, CalcularResumenTurnoAction $calcularResumen): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $usuario->load(['roles.permissions', 'permissions']);

        $turnoActivo = null;
        $terminalHeader = $request->header('X-Terminal-ID');
        if (is_string($terminalHeader) && ctype_digit($terminalHeader)) {
            $turno = TurnoCaja::query()
                ->with(['terminal', 'horario', 'usuarioApertura', 'usuarioCierre', 'movimientos'])
                ->where('terminal_id', (int) $terminalHeader)
                ->whereIn('estado', [EstadoTurnoCaja::Abierto->value, EstadoTurnoCaja::Bloqueado->value])
                ->first();

            if ($turno instanceof TurnoCaja) {
                $turnoActivo = new TurnoCajaResource($turno, $calcularResumen->execute($turno));
            }
        }

        return response()->json([
            'data' => [
                'usuario' => new UsuarioResource($usuario),
                'turno_activo' => $turnoActivo,
            ],
        ]);
    }

    public function logout(Request $request, LogoutUsuarioAction $action): Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $action->execute($usuario);

        return response()->noContent();
    }

    public function verificarPin(VerificarPinRequest $request, VerificarPinAutorizacionAction $action): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $motivo = $request->filled('motivo') ? (string) $request->string('motivo') : null;

        $autorizador = $action->execute(
            solicitante: $usuario,
            pin: (string) $request->string('pin'),
            motivo: $motivo,
        );

        return response()->json([
            'data' => [
                'autorizado' => true,
                'autorizador' => [
                    'id' => $autorizador->id,
                    'nombre' => $autorizador->nombre,
                    'roles' => $autorizador->roles->pluck('name')->values()->all(),
                ],
            ],
        ]);
    }
}
