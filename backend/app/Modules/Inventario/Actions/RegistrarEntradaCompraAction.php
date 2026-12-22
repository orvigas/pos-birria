<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Actions;

use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Inventario\Models\ConversionGlobal;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\SaldoInventario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class RegistrarEntradaCompraAction
{
    public function __construct(
        private RegistrarMovimientoInventarioAction $registrarMovimiento,
    ) {}

    public function execute(
        Insumo $insumo,
        string $cantidadCapturada,
        string $costoUnitarioCapturadoMxn,
        ?int $unidadId = null,
        ?int $proveedorId = null,
        ?int $usuarioId = null,
        ?string $notas = null,
    ): MovimientoInventario {
        /** @var numeric-string $cantidadInput */
        $cantidadInput = bcadd($cantidadCapturada, '0', 4);
        if (bccomp($cantidadInput, '0.0000', 4) <= 0) {
            throw new DomainProblemException(422, 'CANTIDAD_INVALIDA', 'La cantidad de entrada por compra debe ser mayor a cero.');
        }

        /** @var numeric-string $costoInput */
        $costoInput = bcadd($costoUnitarioCapturadoMxn, '0', 4);
        if (bccomp($costoInput, '0.0000', 4) < 0) {
            throw new DomainProblemException(422, 'COSTO_INVALIDO', 'El costo unitario no puede ser negativo.');
        }

        /** @var numeric-string $factor */
        $factor = '1.000000';
        if ($unidadId !== null && $unidadId !== $insumo->unidad_base_id) {
            $conv = ConversionGlobal::query()
                ->where('unidad_origen_id', $unidadId)
                ->where('unidad_destino_id', $insumo->unidad_base_id)
                ->first();

            if ($conv === null) {
                throw new DomainProblemException(
                    422,
                    'CONVERSION_UNIDAD_INVALIDA',
                    'No existe conversión global hacia la unidad base de este insumo.',
                );
            }

            /** @var numeric-string $factor */
            $factor = (string) $conv->factor;
        }

        $cantidadBase = bcmul($cantidadInput, $factor, 4);
        $costoUnitarioBase = bcdiv($costoInput, $factor, 4);

        return DB::transaction(function () use ($insumo, $cantidadBase, $costoUnitarioBase, $proveedorId, $usuarioId, $notas): MovimientoInventario {
            /** @var Insumo $lockedInsumo */
            $lockedInsumo = Insumo::query()->lockForUpdate()->findOrFail($insumo->id);
            $saldo = SaldoInventario::query()->lockForUpdate()->find($lockedInsumo->id);
            /** @var numeric-string $stockActual */
            $stockActual = $saldo !== null ? (string) $saldo->cantidad_actual : '0.0000';
            /** @var numeric-string $stockPositivo */
            $stockPositivo = bccomp($stockActual, '0.0000', 4) > 0 ? $stockActual : '0.0000';

            /** @var numeric-string $costoActual */
            $costoActual = (string) $lockedInsumo->costo_unitario_promedio_mxn;

            // Promedio ponderado: (stock_positivo * costo_actual + entrada * costo_entrada) / (stock_positivo + entrada)
            $valorPrevio = bcmul($stockPositivo, $costoActual, 6);
            $valorEntrada = bcmul($cantidadBase, $costoUnitarioBase, 6);
            $totalStock = bcadd($stockPositivo, $cantidadBase, 6);

            $nuevoCostoPromedio = bccomp($totalStock, '0.000000', 6) > 0
                ? bcdiv(bcadd($valorPrevio, $valorEntrada, 6), $totalStock, 4)
                : $costoUnitarioBase;

            $lockedInsumo->update(['costo_unitario_promedio_mxn' => $nuevoCostoPromedio]);

            if ($proveedorId !== null) {
                $lockedInsumo->proveedores()->syncWithoutDetaching([
                    $proveedorId => ['ultimo_costo_mxn' => $costoUnitarioBase],
                ]);
            }

            return $this->registrarMovimiento->execute(
                insumo: $lockedInsumo,
                tipo: TipoMovimientoInventario::EntradaCompra,
                cantidad: $cantidadBase,
                costoUnitarioMxn: $costoUnitarioBase,
                usuarioId: $usuarioId,
                notas: $notas,
            );
        });
    }
}
