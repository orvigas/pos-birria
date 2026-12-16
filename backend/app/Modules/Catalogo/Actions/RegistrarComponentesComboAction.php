<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\DTOs\ComboComponenteDTO;
use App\Modules\Catalogo\DTOs\ComboGrupoDTO;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\Producto;
use DomainException;
use Illuminate\Support\Facades\DB;

final readonly class RegistrarComponentesComboAction
{
    /**
     * Registra componentes fijos y grupos elegibles de un combo respetando
     * la invariante 5FN de explosión plana a 1 nivel (solo componentes 'simple').
     *
     * @param  list<ComboComponenteDTO>  $componentesFijos
     * @param  list<ComboGrupoDTO>  $gruposElegibles
     */
    public function execute(
        Producto $combo,
        array $componentesFijos = [],
        array $gruposElegibles = [],
    ): void {
        if ($combo->tipo !== TipoProducto::Combo) {
            throw new DomainException('Solo se pueden registrar componentes en un producto de tipo combo.');
        }

        $idsComponentes = [];
        foreach ($componentesFijos as $item) {
            if ($item->cantidad <= 0) {
                throw new DomainException('La cantidad de cada componente fijo debe ser mayor a cero.');
            }
            $idsComponentes[] = $item->componenteProductoId;
        }
        foreach ($gruposElegibles as $grupo) {
            if ($grupo->cantidadRequerida <= 0) {
                throw new DomainException('La cantidad requerida de cada grupo debe ser mayor a cero.');
            }
            foreach ($grupo->opciones as $opcion) {
                $idsComponentes[] = $opcion->productoId;
            }
        }

        $idsUnicos = array_values(array_unique($idsComponentes));
        if ($idsUnicos !== []) {
            $productos = Producto::query()
                ->whereIn('id', $idsUnicos)
                ->get(['id', 'nombre', 'tipo'])
                ->keyBy('id');

            foreach ($idsUnicos as $id) {
                $producto = $productos->get($id);
                if (! $producto instanceof Producto) {
                    throw new DomainException("El producto componente #{$id} no existe.");
                }
                if ($producto->id === $combo->id) {
                    throw new DomainException('Un combo no puede referenciarse a sí mismo.');
                }
                if ($producto->tipo !== TipoProducto::Simple) {
                    throw new DomainException(
                        "El componente '{$producto->nombre}' debe ser de tipo simple (no se permiten combos anidados ni productos especiales).",
                    );
                }
            }
        }

        DB::transaction(function () use ($combo, $componentesFijos, $gruposElegibles): void {
            $syncFijos = [];
            foreach ($componentesFijos as $item) {
                $syncFijos[$item->componenteProductoId] = ['cantidad' => $item->cantidad];
            }
            $combo->componentesCombo()->sync($syncFijos);

            $nombresConservados = [];
            foreach ($gruposElegibles as $grupoDto) {
                $nombresConservados[] = $grupoDto->nombre;

                /** @var ComboGrupo $grupo */
                $grupo = ComboGrupo::query()->updateOrCreate(
                    [
                        'combo_producto_id' => $combo->id,
                        'nombre' => $grupoDto->nombre,
                    ],
                    [
                        'cantidad_requerida' => $grupoDto->cantidadRequerida,
                        'orden_display' => $grupoDto->ordenDisplay,
                    ],
                );

                $syncOpciones = [];
                foreach ($grupoDto->opciones as $opcion) {
                    $syncOpciones[$opcion->productoId] = [
                        'precio_extra_mxn' => $opcion->precioExtraMxn,
                        'activo' => $opcion->activo,
                    ];
                }
                $grupo->opciones()->sync($syncOpciones);
            }

            $combo->gruposCombo()
                ->when($nombresConservados !== [], fn ($q) => $q->whereNotIn('nombre', $nombresConservados))
                ->delete();
        });
    }
}
