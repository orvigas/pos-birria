<?php

declare(strict_types=1);

namespace App\Modules\Recetas\Actions;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Recetas\Models\Receta;
use App\Modules\Recetas\Models\RecetaItem;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class GuardarRecetaAction
{
    /**
     * @param  list<array{insumo_id: int, cantidad_base: string|int|float}>  $items
     */
    public function execute(
        Producto $producto,
        array $items,
        string $rendimientoPorciones = '1.0000',
        ?string $notas = null,
    ): Receta {
        if ($producto->tipo !== TipoProducto::Simple) {
            throw new DomainProblemException(
                422,
                'RECETA_SOLO_PRODUCTO_SIMPLE',
                'Solo los productos de tipo simple pueden tener una receta directa. Los combos se descuentan por sus componentes.',
            );
        }

        /** @var numeric-string $rendimiento */
        $rendimiento = bcadd($rendimientoPorciones, '0', 4);
        if (bccomp($rendimiento, '0.0000', 4) <= 0) {
            throw new DomainProblemException(
                422,
                'RENDIMIENTO_INVALIDO',
                'El rendimiento en porciones debe ser mayor a cero.',
            );
        }

        if ($items === []) {
            throw new DomainProblemException(
                422,
                'RECETA_SIN_INSUMOS',
                'La receta debe contener al menos un insumo.',
            );
        }

        $normalizados = [];
        $vistos = [];
        foreach ($items as $item) {
            $insumoId = (int) $item['insumo_id'];
            if (isset($vistos[$insumoId])) {
                throw new DomainProblemException(
                    422,
                    'INSUMO_DUPLICADO_EN_RECETA',
                    'No se puede repetir el mismo insumo dentro de una receta.',
                );
            }
            $vistos[$insumoId] = true;

            /** @var numeric-string $cantidad */
            $cantidad = bcadd((string) $item['cantidad_base'], '0', 4);
            if (bccomp($cantidad, '0.0000', 4) <= 0) {
                throw new DomainProblemException(
                    422,
                    'CANTIDAD_INSUMO_INVALIDA',
                    'La cantidad base de cada insumo en la receta debe ser mayor a cero.',
                );
            }

            $normalizados[] = [
                'insumo_id' => $insumoId,
                'cantidad_base' => $cantidad,
            ];
        }

        return DB::transaction(static function () use ($producto, $rendimiento, $notas, $normalizados): Receta {
            /** @var ?Receta $receta */
            $receta = Receta::query()
                ->where('producto_id', $producto->id)
                ->where('activa', true)
                ->lockForUpdate()
                ->first();

            if ($receta === null) {
                $receta = Receta::query()->create([
                    'producto_id' => $producto->id,
                    'rendimiento_porciones' => $rendimiento,
                    'activa' => true,
                    'notas' => $notas,
                ]);
            } else {
                $receta->update([
                    'rendimiento_porciones' => $rendimiento,
                    'notas' => $notas,
                ]);
                RecetaItem::query()->where('receta_id', $receta->id)->delete();
            }

            foreach ($normalizados as $row) {
                RecetaItem::query()->create([
                    'receta_id' => $receta->id,
                    'insumo_id' => $row['insumo_id'],
                    'cantidad_base' => $row['cantidad_base'],
                ]);
            }

            return $receta->load('items.insumo');
        });
    }
}
