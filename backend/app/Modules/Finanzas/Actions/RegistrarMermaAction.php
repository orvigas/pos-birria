<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Actions;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Finanzas\Models\Merma;
use App\Modules\Finanzas\Models\MermaInsumo;
use App\Modules\Finanzas\Models\MermaProducto;
use App\Modules\Inventario\Actions\RegistrarMovimientoInventarioAction;
use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Inventario\Models\ConversionGlobal;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Recetas\Models\Receta;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class RegistrarMermaAction
{
    public function __construct(
        private RegistrarMovimientoInventarioAction $registrarMovimiento,
    ) {}

    public function registrarMermaInsumo(
        Insumo $insumo,
        int $motivoId,
        string $cantidadCapturada,
        int $unidadId,
        int $usuarioId,
        ?int $turnoCajaId = null,
        ?string $notas = null,
    ): Merma {
        /** @var numeric-string $cantidadInput */
        $cantidadInput = bcadd($cantidadCapturada, '0', 4);
        if (bccomp($cantidadInput, '0.0000', 4) <= 0) {
            throw new DomainProblemException(422, 'CANTIDAD_INVALIDA', 'La cantidad de la merma debe ser mayor a cero.');
        }

        /** @var numeric-string $factor */
        $factor = '1.000000';
        if ($unidadId !== $insumo->unidad_base_id) {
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
        /** @var numeric-string $costoUnit */
        $costoUnit = (string) $insumo->costo_unitario_promedio_mxn;
        $costoTotal = bcadd(bcmul($cantidadBase, $costoUnit, 4), '0', 2);

        return DB::transaction(function () use ($insumo, $motivoId, $cantidadInput, $unidadId, $cantidadBase, $costoUnit, $costoTotal, $usuarioId, $turnoCajaId, $notas): Merma {
            $merma = Merma::query()->create([
                'turno_caja_id' => $turnoCajaId,
                'motivo_id' => $motivoId,
                'costo_total_mxn' => $costoTotal,
                'usuario_id' => $usuarioId,
                'notas' => $notas,
            ]);

            MermaInsumo::query()->create([
                'merma_id' => $merma->id,
                'insumo_id' => $insumo->id,
                'cantidad' => $cantidadInput,
                'unidad_id' => $unidadId,
            ]);

            $this->registrarMovimiento->execute(
                insumo: $insumo,
                tipo: TipoMovimientoInventario::SalidaMerma,
                cantidad: bcmul($cantidadBase, '-1', 4),
                costoUnitarioMxn: $costoUnit,
                usuarioId: $usuarioId,
                notas: "Merma insumo #{$merma->id}".($notas ? " · {$notas}" : ''),
            );

            return $merma;
        });
    }

    public function registrarMermaProducto(
        Producto $producto,
        int $motivoId,
        int $cantidad,
        int $usuarioId,
        ?int $turnoCajaId = null,
        ?string $notas = null,
    ): Merma {
        if ($producto->tipo !== TipoProducto::Simple) {
            throw new DomainProblemException(
                422,
                'MERMA_SOLO_PRODUCTO_SIMPLE',
                'La merma de producto preparado solo admite productos de tipo simple.',
            );
        }

        if ($cantidad <= 0) {
            throw new DomainProblemException(422, 'CANTIDAD_INVALIDA', 'La cantidad debe ser mayor a cero.');
        }

        return DB::transaction(function () use ($producto, $motivoId, $cantidad, $usuarioId, $turnoCajaId, $notas): Merma {
            /** @var ?Receta $receta */
            $receta = Receta::query()
                ->with(['items.insumo'])
                ->where('producto_id', $producto->id)
                ->where('activa', true)
                ->first();

            /** @var numeric-string $costoTotal4 */
            $costoTotal4 = '0.0000';
            /** @var list<array{insumo: Insumo, consumo: numeric-string, costo: numeric-string}> $descuentos */
            $descuentos = [];

            if ($receta !== null) {
                /** @var numeric-string $rendimiento */
                $rendimiento = (string) $receta->rendimiento_porciones;
                if (bccomp($rendimiento, '0.0000', 4) > 0) {
                    foreach ($receta->items as $item) {
                        if ($item->insumo === null) {
                            continue;
                        }
                        /** @var numeric-string $base */
                        $base = (string) $item->cantidad_base;
                        $consumo = bcdiv(bcmul($base, (string) $cantidad, 6), $rendimiento, 4);
                        if (bccomp($consumo, '0.0000', 4) <= 0) {
                            continue;
                        }
                        /** @var numeric-string $costoUnit */
                        $costoUnit = (string) $item->insumo->costo_unitario_promedio_mxn;
                        $costoTotal4 = bcadd($costoTotal4, bcmul($consumo, $costoUnit, 4), 4);
                        $descuentos[] = [
                            'insumo' => $item->insumo,
                            'consumo' => $consumo,
                            'costo' => $costoUnit,
                        ];
                    }
                }
            }

            $costoTotal = bcadd($costoTotal4, '0', 2);

            $merma = Merma::query()->create([
                'turno_caja_id' => $turnoCajaId,
                'motivo_id' => $motivoId,
                'costo_total_mxn' => $costoTotal,
                'usuario_id' => $usuarioId,
                'notas' => $notas,
            ]);

            MermaProducto::query()->create([
                'merma_id' => $merma->id,
                'producto_id' => $producto->id,
                'cantidad' => $cantidad,
            ]);

            foreach ($descuentos as $d) {
                $this->registrarMovimiento->execute(
                    insumo: $d['insumo'],
                    tipo: TipoMovimientoInventario::SalidaMerma,
                    cantidad: bcmul($d['consumo'], '-1', 4),
                    costoUnitarioMxn: $d['costo'],
                    usuarioId: $usuarioId,
                    notas: "Merma producto {$producto->nombre} (#{$merma->id})".($notas ? " · {$notas}" : ''),
                );
            }

            return $merma;
        });
    }
}
