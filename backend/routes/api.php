<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Pos\Http\Controllers\TurnoCajaController;
use App\Modules\Seguridad\Http\Controllers\AuthController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    Route::prefix('auth')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])->name('api.v1.auth.login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
            Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::post('/verificar-pin', [AuthController::class, 'verificarPin'])->name('api.v1.auth.verificar-pin');
        });
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/catalogo/horarios', static function (): JsonResponse {
            return response()->json([
                'data' => Horario::query()->activos()->orderBy('nombre')->get(['id', 'nombre', 'hora_inicio', 'hora_fin']),
            ]);
        })->name('api.v1.catalogo.horarios');

        Route::prefix('caja')->group(function (): void {
            Route::get('/turno-activo', [TurnoCajaController::class, 'activo'])->name('api.v1.caja.turno-activo');
            Route::post('/turnos/abrir', [TurnoCajaController::class, 'abrir'])->name('api.v1.caja.turnos.abrir');
            Route::post('/turnos/{turno}/movimientos', [TurnoCajaController::class, 'registrarMovimiento'])->name('api.v1.caja.turnos.movimientos');
            Route::post('/turnos/{turno}/cerrar', [TurnoCajaController::class, 'cerrar'])->name('api.v1.caja.turnos.cerrar');
        });
    });
});
