<?php

declare(strict_types=1);

namespace App\Modules\Marketing\Http\Controllers;

use App\Modules\Marketing\Services\CuponService;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class PosCuponController
{
    public function __construct(
        private CuponService $cuponService,
    ) {}

    public function validar(Request $request, string $codigo): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('pos.ordenes.crear')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para validar cupones.');
        }

        $subtotalParam = $request->query('subtotal_mxn', '0');
        $subtotal = is_numeric($subtotalParam) ? max(0.0, (float) $subtotalParam) : 0.0;

        $resultado = $this->cuponService->validarParaOrden($codigo, $subtotal, bloquear: false);

        $cupon = $resultado['cupon'];
        $campana = $resultado['campana'];
        $producto = $resultado['producto'];

        return response()->json([
            'data' => [
                'codigo' => $cupon->codigo,
                'estado' => $cupon->estado,
                'campana_id' => $campana->id,
                'campana_nombre' => $campana->nombre,
                'campana_tipo' => $campana->tipo,
                'producto_regalo_id' => $producto->id,
                'producto_regalo_nombre' => $producto->nombre,
                'descuento_mxn' => number_format($resultado['descuento_mxn'], 2, '.', ''),
                'consumo_minimo_mxn' => number_format($resultado['consumo_minimo_mxn'], 2, '.', ''),
                'expira_en' => $cupon->expira_en?->toIso8601String(),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
