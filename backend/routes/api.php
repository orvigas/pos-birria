<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Modules\Catalogo\Http\Controllers\CatalogoAdminControlController;
use App\Modules\Catalogo\Http\Controllers\CatalogoPublicoController;
use App\Modules\Catalogo\Http\Controllers\CatalogoSyncController;
use App\Modules\Catalogo\Http\Controllers\ComboController;
use App\Modules\Catalogo\Http\Controllers\HorarioController;
use App\Modules\Catalogo\Http\Controllers\HorarioExcepcionController;
use App\Modules\Catalogo\Http\Controllers\ImagenController;
use App\Modules\Catalogo\Http\Controllers\ModificadorController;
use App\Modules\Catalogo\Http\Controllers\ProductoController;
use App\Modules\Catalogo\Http\Controllers\ProductoImagenController;
use App\Modules\Configuracion\Http\Controllers\ConfiguracionAdminController;
use App\Modules\Configuracion\Http\Controllers\ConfiguracionPublicaController;
use App\Modules\Finanzas\Http\Controllers\FinanzasCatalogoController;
use App\Modules\Finanzas\Http\Controllers\GastoController;
use App\Modules\Finanzas\Http\Controllers\MermaController;
use App\Modules\Finanzas\Http\Controllers\ReporteFinancieroController;
use App\Modules\Inventario\Http\Controllers\InsumoController;
use App\Modules\Inventario\Http\Controllers\InventarioCatalogoController;
use App\Modules\Marketing\Http\Controllers\MarketingAdminController;
use App\Modules\Marketing\Http\Controllers\PosCuponController;
use App\Modules\Meta\Http\Controllers\FacebookAdminController;
use App\Modules\Meta\Http\Controllers\FacebookFeedPublicoController;
use App\Modules\Pos\Http\Controllers\OrdenAlertaController;
use App\Modules\Pos\Http\Controllers\OrdenComprobanteController;
use App\Modules\Pos\Http\Controllers\OrdenController;
use App\Modules\Pos\Http\Controllers\PosCatalogosController;
use App\Modules\Pos\Http\Controllers\RepartoController;
use App\Modules\Pos\Http\Controllers\TurnoCajaController;
use App\Modules\Recetas\Http\Controllers\RecetaController;
use App\Modules\Seguridad\Http\Controllers\AuthController;
use App\Modules\Seguridad\Http\Controllers\PushSubscriptionController;
use App\Modules\Seguridad\Http\Controllers\UsuarioController;
use App\Modules\Sistema\Http\Controllers\ClienteErrorCriticoController;
use App\Modules\WhatsApp\Http\Controllers\BotNluController;
use App\Modules\WhatsApp\Http\Controllers\ReglaUpsellController;
use App\Modules\WhatsApp\Http\Controllers\WhatsAppHandoffController;
use App\Modules\WhatsApp\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');
    Route::get('/publico/catalogo', CatalogoPublicoController::class)
        ->middleware('throttle:publico')
        ->name('api.v1.publico.catalogo');
    Route::get('/publico/configuracion', ConfiguracionPublicaController::class)
        ->middleware('throttle:publico')
        ->name('api.v1.publico.configuracion');
    Route::get('/publico/facebook-feed', FacebookFeedPublicoController::class)
        ->middleware('throttle:publico')
        ->name('api.v1.publico.facebook-feed');
    Route::get('/publico/rastreo/{token}', [RepartoController::class, 'rastreoPublico'])
        ->middleware('throttle:publico')
        ->name('api.v1.publico.rastreo');
    Route::match(['get', 'post'], '/reparto/osmand', [RepartoController::class, 'osmand'])
        ->middleware('throttle:api')
        ->name('api.v1.reparto.osmand');

    Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])
        ->name('api.v1.webhooks.whatsapp.verify');
    Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])
        ->name('api.v1.webhooks.whatsapp.receive');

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
            Route::post('/horarios', [HorarioController::class, 'store'])->name('horarios.store');
            Route::put('/horarios/{horario}', [HorarioController::class, 'update'])->name('horarios.update');
            Route::delete('/horarios/{horario}', [HorarioController::class, 'destroy'])->name('horarios.destroy');
            Route::get('/horarios/excepciones', [HorarioExcepcionController::class, 'index'])->name('horarios.excepciones.index');
            Route::post('/horarios/excepciones', [HorarioExcepcionController::class, 'store'])->name('horarios.excepciones.store');
            Route::patch('/horarios/excepciones/{excepcion}', [HorarioExcepcionController::class, 'update'])->name('horarios.excepciones.update');
            Route::delete('/horarios/excepciones/{excepcion}', [HorarioExcepcionController::class, 'destroy'])->name('horarios.excepciones.destroy');
            Route::get('/sync', CatalogoSyncController::class)->name('sync');
            Route::get('/combos', [ComboController::class, 'index'])->name('combos.index');
            Route::patch('/combo-grupos/{grupo}', [ComboController::class, 'update'])->whereNumber('grupo')->name('combo-grupos.update');
            Route::get('/productos', [ProductoController::class, 'index'])->name('productos.index');
            Route::post('/productos', [ProductoController::class, 'store'])->name('productos.store');
            Route::get('/productos/{producto}', [ProductoController::class, 'show'])->name('productos.show');
            Route::put('/productos/{producto}', [ProductoController::class, 'update'])->name('productos.update');
            Route::patch('/productos/{producto}/agotado', [ProductoController::class, 'toggleAgotado'])->name('productos.agotado');
            Route::post('/productos/{producto}/restaurar', [ProductoController::class, 'restore'])->whereNumber('producto')->name('productos.restaurar');
            Route::delete('/productos/{producto}', [ProductoController::class, 'destroy'])->name('productos.destroy');
            Route::get('/productos/{producto}/imagenes', [ProductoImagenController::class, 'index'])->name('productos.imagenes.index');
            Route::post('/productos/{producto}/imagenes', [ProductoImagenController::class, 'store'])->name('productos.imagenes.store');
            Route::patch('/productos/{producto}/imagenes/{imagen}', [ProductoImagenController::class, 'update'])->name('productos.imagenes.update');
            Route::delete('/productos/{producto}/imagenes/{imagen}', [ProductoImagenController::class, 'destroy'])->name('productos.imagenes.destroy');
            Route::get('/imagenes', [ImagenController::class, 'index'])->name('imagenes.index');
            Route::post('/imagenes', [ImagenController::class, 'store'])->name('imagenes.store');
            Route::delete('/imagenes/{imagen}', [ImagenController::class, 'destroy'])->name('imagenes.destroy');
            Route::get('/modificadores', [ModificadorController::class, 'index'])->name('modificadores.index');
            Route::post('/modificadores', [ModificadorController::class, 'store'])->name('modificadores.store');
            Route::put('/modificadores/{modificador}', [ModificadorController::class, 'update'])->name('modificadores.update');
            Route::delete('/modificadores/{modificador}', [ModificadorController::class, 'destroy'])->name('modificadores.destroy');
            Route::get('/reglas-upsell', [ReglaUpsellController::class, 'index'])->name('reglas-upsell.index');
            Route::post('/reglas-upsell', [ReglaUpsellController::class, 'store'])->name('reglas-upsell.store');
            Route::put('/reglas-upsell/{regla}', [ReglaUpsellController::class, 'update'])->name('reglas-upsell.update');
            Route::delete('/reglas-upsell/{regla}', [ReglaUpsellController::class, 'destroy'])->name('reglas-upsell.destroy');
        });

        Route::prefix('seguridad/usuarios')->name('api.v1.seguridad.usuarios.')->group(function (): void {
            Route::get('/', [UsuarioController::class, 'index'])->name('index');
            Route::post('/', [UsuarioController::class, 'store'])->name('store');
            Route::put('/{usuario}', [UsuarioController::class, 'update'])->name('update');
            Route::delete('/{usuario}', [UsuarioController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('seguridad/push')->name('api.v1.seguridad.push.')->group(function (): void {
            Route::get('/vapid-key', [PushSubscriptionController::class, 'vapidKey'])->name('vapid-key');
            Route::post('/suscripciones', [PushSubscriptionController::class, 'store'])->name('suscripciones.store');
            Route::delete('/suscripciones', [PushSubscriptionController::class, 'destroy'])->name('suscripciones.destroy');
        });

        Route::prefix('configuracion')->name('api.v1.configuracion.')->group(function (): void {
            Route::get('/bloques', [ConfiguracionAdminController::class, 'bloques'])->name('bloques');
            Route::put('/parametros/lote', [ConfiguracionAdminController::class, 'actualizarLote'])->name('parametros.lote');
            Route::post('/bot-nlu/probar', [BotNluController::class, 'probar'])->middleware('throttle:10,1')->name('bot-nlu.probar');
            Route::get('/secciones', [ConfiguracionAdminController::class, 'seccionesIndex'])->name('secciones.index');
            Route::post('/secciones', [ConfiguracionAdminController::class, 'seccionStore'])->name('secciones.store');
            Route::put('/secciones/{seccion}', [ConfiguracionAdminController::class, 'seccionUpdate'])->name('secciones.update');
            Route::delete('/secciones/{seccion}', [ConfiguracionAdminController::class, 'seccionDestroy'])->name('secciones.destroy');
            Route::post('/parametros', [ConfiguracionAdminController::class, 'parametroStore'])->name('parametros.store');
            Route::delete('/parametros/{parametro}', [ConfiguracionAdminController::class, 'parametroDestroy'])->name('parametros.destroy');
        });

        Route::get('caja/catalogos-gasto', [TurnoCajaController::class, 'catalogosGasto'])->name('api.v1.caja.catalogos-gasto');

        Route::prefix('caja/turnos')->name('api.v1.caja.turnos.')->group(function (): void {
            Route::get('/', [TurnoCajaController::class, 'index'])->name('index');
            Route::post('/', [TurnoCajaController::class, 'store'])->name('store');
            Route::get('/activo', [TurnoCajaController::class, 'activo'])->name('activo');
            Route::get('/{turno}', [TurnoCajaController::class, 'show'])->name('show');
            Route::get('/{turno}/movimientos', [TurnoCajaController::class, 'movimientos'])->name('movimientos.index');
            Route::post('/{turno}/movimientos', [TurnoCajaController::class, 'registrarMovimiento'])->name('movimientos.store');
            Route::patch('/{turno}/horario', [TurnoCajaController::class, 'actualizarHorario'])
                ->middleware('can:catalogo.gestionar')
                ->name('horario.update');
            Route::post('/{turno}/cierre', [TurnoCajaController::class, 'cerrar'])->name('cierre');
        });

        Route::prefix('pos')->name('api.v1.pos.')->group(function (): void {
            Route::get('/catalogos', PosCatalogosController::class)->name('catalogos');
            Route::get('/cupones/{codigo}', [PosCuponController::class, 'validar'])->name('cupones.validar');
            Route::get('/reparto/ordenes', [OrdenController::class, 'repartoIndex'])->name('reparto.ordenes');
            Route::get('/reparto/mi-estado', [RepartoController::class, 'showMiEstado'])->name('reparto.mi-estado.show');
            Route::patch('/reparto/mi-estado', [RepartoController::class, 'miEstado'])->name('reparto.mi-estado');
            Route::get('/reparto/disponibles', [RepartoController::class, 'disponibles'])->name('reparto.disponibles');
            Route::post('/reparto/tracking-token', [RepartoController::class, 'regenerarTokenTracking'])->name('reparto.tracking-token');
            Route::post('/reparto/ubicacion', [RepartoController::class, 'registrarUbicacion'])->name('reparto.ubicacion');

            Route::post('/ventas-offline/descartar', [OrdenController::class, 'descartarVentaOffline'])->name('ventas-offline.descartar');

            Route::prefix('ordenes')->name('ordenes.')->group(function (): void {
                Route::get('/', [OrdenController::class, 'index'])->name('index');
                Route::post('/', [OrdenController::class, 'store'])->name('store');
                Route::get('/alertas', OrdenAlertaController::class)->name('alertas');
                Route::get('/{orden}', [OrdenController::class, 'show'])->name('show');
                Route::get('/{orden}/comprobante', [OrdenComprobanteController::class, 'show'])->name('comprobante.show');
                Route::post('/{orden}/validar-pago', [OrdenComprobanteController::class, 'validar'])->name('validar-pago');
                Route::post('/{orden}/rechazar-pago', [OrdenComprobanteController::class, 'rechazar'])->name('rechazar-pago');
                Route::patch('/{orden}/estado-operativo', [OrdenController::class, 'actualizarEstadoOperativo'])->name('estado-operativo');
                Route::post('/{orden}/pagos', [OrdenController::class, 'registrarPagos'])->name('pagos.store');
                Route::post('/{orden}/cancelacion', [OrdenController::class, 'cancelarOrden'])->name('cancelacion');
                Route::post('/{orden}/items/{item}/cancelacion', [OrdenController::class, 'cancelarItem'])->name('items.cancelacion');
            });
        });

        Route::prefix('inventario')->name('api.v1.inventario.')->group(function (): void {
            Route::get('/catalogos', InventarioCatalogoController::class)->name('catalogos');

            Route::prefix('insumos')->name('insumos.')->group(function (): void {
                Route::get('/', [InsumoController::class, 'index'])->name('index');
                Route::post('/', [InsumoController::class, 'store'])->name('store');
                Route::get('/{insumo}', [InsumoController::class, 'show'])->name('show');
                Route::put('/{insumo}', [InsumoController::class, 'update'])->name('update');
                Route::delete('/{insumo}', [InsumoController::class, 'destroy'])->name('destroy');
                Route::get('/{insumo}/movimientos', [InsumoController::class, 'movimientosIndex'])->name('movimientos.index');
                Route::post('/{insumo}/movimientos', [InsumoController::class, 'registrarMovimiento'])->name('movimientos.store');
            });
        });

        Route::prefix('recetas')->name('api.v1.recetas.')->group(function (): void {
            Route::get('/productos/{producto}', [RecetaController::class, 'showProducto'])->name('productos.show');
            Route::put('/productos/{producto}', [RecetaController::class, 'upsertProducto'])->name('productos.upsert');
            Route::get('/empaques/{producto}', [RecetaController::class, 'showEmpaques'])->name('empaques.show');
            Route::put('/empaques/{producto}', [RecetaController::class, 'upsertEmpaques'])->name('empaques.upsert');
            Route::get('/modificadores/{modificador}', [RecetaController::class, 'showModificador'])->name('modificadores.show');
            Route::put('/modificadores/{modificador}', [RecetaController::class, 'upsertModificador'])->name('modificadores.upsert');
        });

        Route::prefix('finanzas')->name('api.v1.finanzas.')->group(function (): void {
            Route::get('/catalogos', FinanzasCatalogoController::class)->name('catalogos');

            Route::prefix('mermas')->name('mermas.')->group(function (): void {
                Route::get('/', [MermaController::class, 'index'])->name('index');
                Route::post('/', [MermaController::class, 'store'])->name('store');
                Route::get('/{merma}', [MermaController::class, 'show'])->name('show');
            });

            Route::prefix('gastos')->name('gastos.')->group(function (): void {
                Route::get('/', [GastoController::class, 'index'])->name('index');
                Route::post('/', [GastoController::class, 'store'])->name('store');
                Route::get('/{gasto}', [GastoController::class, 'show'])->name('show');
                Route::put('/{gasto}', [GastoController::class, 'update'])->name('update');
                Route::delete('/{gasto}', [GastoController::class, 'destroy'])->name('destroy');
            });

            Route::prefix('reportes')->name('reportes.')->group(function (): void {
                Route::get('/resumen', [ReporteFinancieroController::class, 'resumen'])->name('resumen');
                Route::get('/exportar-csv', [ReporteFinancieroController::class, 'exportarCsv'])->name('exportar-csv');
                Route::post('/enviar-correo', [ReporteFinancieroController::class, 'enviarCorreo'])
                    ->middleware('throttle:reportes-email')
                    ->name('enviar-correo');
            });
        });

        Route::prefix('whatsapp/conversaciones')->name('api.v1.whatsapp.conversaciones.')->group(function (): void {
            Route::get('/', [WhatsAppHandoffController::class, 'index'])->name('index');
            Route::get('/{conversacion}/mensajes', [WhatsAppHandoffController::class, 'mensajes'])->name('mensajes');
            Route::post('/{conversacion}/tomar', [WhatsAppHandoffController::class, 'tomar'])->name('tomar');
            Route::post('/{conversacion}/mensajes', [WhatsAppHandoffController::class, 'responder'])->name('responder');
            Route::post('/{conversacion}/resolver', [WhatsAppHandoffController::class, 'resolver'])->name('resolver');
        });

        Route::prefix('admin/catalogo')->middleware('can:catalogo.gestionar')->name('api.v1.admin.catalogo.')->group(function (): void {
            Route::get('/menu-override', [CatalogoAdminControlController::class, 'showOverride'])->name('menu-override.show');
            Route::post('/menu-override', [CatalogoAdminControlController::class, 'updateOverride'])->name('menu-override.update');
            Route::post('/cache/invalidar', [CatalogoAdminControlController::class, 'invalidarCache'])->name('cache.invalidar');
        });

        Route::prefix('admin/facebook')->middleware('can:catalogo.gestionar')->name('api.v1.admin.facebook.')->group(function (): void {
            Route::get('/estado', [FacebookAdminController::class, 'estado'])->name('estado');
            Route::get('/publicaciones', [FacebookAdminController::class, 'publicaciones'])->name('publicaciones');
            Route::post('/publicar', [FacebookAdminController::class, 'publicar'])->name('publicar');
        });

        Route::prefix('admin/marketing')->middleware('can:catalogo.gestionar')->name('api.v1.admin.marketing.')->group(function (): void {
            Route::get('/campanas', [MarketingAdminController::class, 'indexCampanas'])->name('campanas.index');
            Route::post('/campanas', [MarketingAdminController::class, 'storeCampana'])->name('campanas.store');
            Route::patch('/campanas/{campana}', [MarketingAdminController::class, 'updateCampana'])->name('campanas.update');
            Route::get('/cupones', [MarketingAdminController::class, 'indexCupones'])->name('cupones.index');
            Route::post('/cupones', [MarketingAdminController::class, 'storeCupon'])->name('cupones.store');
        });

        Route::post('/sistema/errores-criticos', ClienteErrorCriticoController::class)
            ->middleware('throttle:errores-criticos-client')
            ->name('api.v1.sistema.errores-criticos');
    });
});
