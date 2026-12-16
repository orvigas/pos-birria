<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Modules\Catalogo\Http\Controllers\CatalogoSyncController;
use App\Modules\Catalogo\Http\Controllers\HorarioController;
use App\Modules\Catalogo\Http\Controllers\ProductoController;
use App\Modules\Pos\Http\Controllers\OrdenController;
use App\Modules\Pos\Http\Controllers\PosCatalogosController;
use App\Modules\Pos\Http\Controllers\TurnoCajaController;
use App\Modules\Seguridad\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    Route::prefix('auth')->group(function (): void {
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:auth-login')
            ->name('api.v1.auth.login');

        Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
            Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
            Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::post('/verificar-pin', [AuthController::class, 'verificarPin'])->name('api.v1.auth.verificar-pin');
        });
    });

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::prefix('catalogo')->name('api.v1.catalogo.')->group(function (): void {
            Route::get('/horarios', [HorarioController::class, 'index'])->name('horarios.index');
            Route::get('/sync', CatalogoSyncController::class)->name('sync');
            Route::get('/productos', [ProductoController::class, 'index'])->name('productos.index');
            Route::get('/productos/{producto}', [ProductoController::class, 'show'])->name('productos.show');
        });

        Route::prefix('caja/turnos')->name('api.v1.caja.turnos.')->group(function (): void {
            Route::get('/', [TurnoCajaController::class, 'index'])->name('index');
            Route::post('/', [TurnoCajaController::class, 'store'])->name('store');
            Route::get('/activo', [TurnoCajaController::class, 'activo'])->name('activo');
            Route::get('/{turno}', [TurnoCajaController::class, 'show'])->name('show');
            Route::get('/{turno}/movimientos', [TurnoCajaController::class, 'movimientos'])->name('movimientos.index');
            Route::post('/{turno}/movimientos', [TurnoCajaController::class, 'registrarMovimiento'])->name('movimientos.store');
            Route::post('/{turno}/cierre', [TurnoCajaController::class, 'cerrar'])->name('cierre');
        });

        Route::prefix('pos')->name('api.v1.pos.')->group(function (): void {
            Route::get('/catalogos', PosCatalogosController::class)->name('catalogos');

            Route::prefix('ordenes')->name('ordenes.')->group(function (): void {
                Route::get('/', [OrdenController::class, 'index'])->name('index');
                Route::post('/', [OrdenController::class, 'store'])->name('store');
                Route::get('/{orden}', [OrdenController::class, 'show'])->name('show');
                Route::post('/{orden}/pagos', [OrdenController::class, 'registrarPagos'])->name('pagos.store');
                Route::post('/{orden}/cancelacion', [OrdenController::class, 'cancelarOrden'])->name('cancelacion');
                Route::post('/{orden}/items/{item}/cancelacion', [OrdenController::class, 'cancelarItem'])->name('items.cancelacion');
            });
        });
    });
});
