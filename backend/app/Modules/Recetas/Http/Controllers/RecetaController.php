<?php

declare(strict_types=1);

namespace App\Modules\Recetas\Http\Controllers;

use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Recetas\Actions\GuardarRecetaAction;
use App\Modules\Recetas\Models\ModificadorInsumo;
use App\Modules\Recetas\Models\Receta;
use App\Modules\Recetas\Models\RecetaEmpaqueCanal;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final readonly class RecetaController
{
    public function showProducto(Request $request, Producto $producto): JsonResponse
    {
        $this->ensurePermission($request, 'recetas.gestionar');

        /** @var ?Receta $receta */
        $receta = Receta::query()
            ->with(['items.insumo.unidadBase'])
            ->where('producto_id', $producto->id)
            ->where('activa', true)
            ->first();

        return response()->json([
            'data' => $this->serializeRecetaProducto($producto, $receta),
        ])->header('Cache-Control', 'no-store');
    }

    public function upsertProducto(
        Request $request,
        Producto $producto,
        GuardarRecetaAction $guardarReceta,
    ): JsonResponse {
        $this->ensurePermission($request, 'recetas.gestionar');

        /** @var array{
         *   rendimiento_porciones?: string|int|float,
         *   notas?: ?string,
         *   items: list<array{insumo_id: int, cantidad_base: string|int|float}>
         * } $validated
         */
        $validated = $request->validate([
            'rendimiento_porciones' => ['nullable', 'numeric', 'gt:0'],
            'notas' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.insumo_id' => ['required', 'integer', Rule::exists(Insumo::class, 'id')->whereNull('eliminado_en')],
            'items.*.cantidad_base' => ['required', 'numeric', 'gt:0'],
        ]);

        $receta = $guardarReceta->execute(
            producto: $producto,
            items: $validated['items'],
            rendimientoPorciones: (string) ($validated['rendimiento_porciones'] ?? '1.0000'),
            notas: isset($validated['notas']) ? trim($validated['notas']) : null,
        );

        $receta->load('items.insumo.unidadBase');

        return response()->json([
            'data' => $this->serializeRecetaProducto($producto, $receta),
        ])->header('Cache-Control', 'no-store');
    }

    public function showEmpaques(Request $request, Producto $producto): JsonResponse
    {
        $this->ensurePermission($request, 'recetas.gestionar');

        $rows = RecetaEmpaqueCanal::query()
            ->with(['canalVenta:id,codigo,nombre', 'insumo.unidadBase'])
            ->where('producto_id', $producto->id)
            ->orderBy('canal_venta_id')
            ->orderBy('insumo_id')
            ->get();

        return response()->json([
            'data' => [
                'producto_id' => $producto->id,
                'producto_nombre' => $producto->nombre,
                'producto_tipo' => $producto->tipo->value,
                'empaques' => $rows->map(static fn (RecetaEmpaqueCanal $row): array => [
                    'canal_venta_id' => $row->canal_venta_id,
                    'canal_codigo' => $row->canalVenta?->codigo,
                    'canal_nombre' => $row->canalVenta?->nombre,
                    'insumo_id' => $row->insumo_id,
                    'insumo_nombre' => $row->insumo?->nombre,
                    'unidad_codigo' => $row->insumo?->unidadBase?->codigo,
                    'cantidad_base' => (string) $row->cantidad_base,
                ])->values()->all(),
                'links' => [
                    'self' => route('api.v1.recetas.empaques.show', ['producto' => $producto->id]),
                    'receta' => route('api.v1.recetas.productos.show', ['producto' => $producto->id]),
                    'producto' => route('api.v1.catalogo.productos.show', ['producto' => $producto->id]),
                ],
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function upsertEmpaques(Request $request, Producto $producto): JsonResponse
    {
        $this->ensurePermission($request, 'recetas.gestionar');

        /** @var array{
         *   empaques: list<array{canal_venta_id: int, insumo_id: int, cantidad_base: string|int|float}>
         * } $validated
         */
        $validated = $request->validate([
            'empaques' => ['present', 'array'],
            'empaques.*.canal_venta_id' => ['required', 'integer', Rule::exists(CanalVenta::class, 'id')->whereNull('eliminado_en')],
            'empaques.*.insumo_id' => ['required', 'integer', Rule::exists(Insumo::class, 'id')->whereNull('eliminado_en')],
            'empaques.*.cantidad_base' => ['required', 'numeric', 'gt:0'],
        ]);

        $vistos = [];
        foreach ($validated['empaques'] as $emp) {
            $key = $emp['canal_venta_id'].'-'.$emp['insumo_id'];
            if (isset($vistos[$key])) {
                throw new DomainProblemException(422, 'EMPAQUE_DUPLICADO', 'No se puede repetir el mismo insumo de empaque en el mismo canal.');
            }
            $vistos[$key] = true;
        }

        DB::transaction(static function () use ($producto, $validated): void {
            RecetaEmpaqueCanal::query()->where('producto_id', $producto->id)->delete();

            foreach ($validated['empaques'] as $emp) {
                RecetaEmpaqueCanal::query()->create([
                    'producto_id' => $producto->id,
                    'canal_venta_id' => $emp['canal_venta_id'],
                    'insumo_id' => $emp['insumo_id'],
                    'cantidad_base' => bcadd((string) $emp['cantidad_base'], '0', 4),
                ]);
            }
        });

        return $this->showEmpaques($request, $producto);
    }

    public function showModificador(Request $request, Modificador $modificador): JsonResponse
    {
        $this->ensurePermission($request, 'recetas.gestionar');

        $rows = ModificadorInsumo::query()
            ->with(['insumo.unidadBase'])
            ->where('modificador_id', $modificador->id)
            ->orderBy('insumo_id')
            ->get();

        return response()->json([
            'data' => [
                'modificador_id' => $modificador->id,
                'modificador_nombre' => $modificador->nombre,
                'precio_extra_mxn' => (string) $modificador->precio_extra_mxn,
                'insumos' => $rows->map(static fn (ModificadorInsumo $row): array => [
                    'insumo_id' => $row->insumo_id,
                    'insumo_nombre' => $row->insumo?->nombre,
                    'unidad_codigo' => $row->insumo?->unidadBase?->codigo,
                    'cantidad_base' => (string) $row->cantidad_base,
                ])->values()->all(),
                'links' => [
                    'self' => route('api.v1.recetas.modificadores.show', ['modificador' => $modificador->id]),
                ],
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function upsertModificador(Request $request, Modificador $modificador): JsonResponse
    {
        $this->ensurePermission($request, 'recetas.gestionar');

        /** @var array{
         *   insumos: list<array{insumo_id: int, cantidad_base: string|int|float}>
         * } $validated
         */
        $validated = $request->validate([
            'insumos' => ['present', 'array'],
            'insumos.*.insumo_id' => ['required', 'integer', Rule::exists(Insumo::class, 'id')->whereNull('eliminado_en')],
            'insumos.*.cantidad_base' => ['required', 'numeric', 'gt:0'],
        ]);

        $vistos = [];
        foreach ($validated['insumos'] as $item) {
            if (isset($vistos[$item['insumo_id']])) {
                throw new DomainProblemException(422, 'INSUMO_DUPLICADO_MODIFICADOR', 'No se puede repetir el mismo insumo en un modificador.');
            }
            $vistos[$item['insumo_id']] = true;
        }

        DB::transaction(static function () use ($modificador, $validated): void {
            ModificadorInsumo::query()->where('modificador_id', $modificador->id)->delete();

            foreach ($validated['insumos'] as $item) {
                ModificadorInsumo::query()->create([
                    'modificador_id' => $modificador->id,
                    'insumo_id' => $item['insumo_id'],
                    'cantidad_base' => bcadd((string) $item['cantidad_base'], '0', 4),
                ]);
            }
        });

        return $this->showModificador($request, $modificador);
    }

    /** @return array<string, mixed> */
    private function serializeRecetaProducto(Producto $producto, ?Receta $receta): array
    {
        /** @var numeric-string $costoTotalReceta */
        $costoTotalReceta = '0.0000';
        $itemsPayload = [];

        if ($receta !== null) {
            foreach ($receta->items as $item) {
                /** @var numeric-string $cantidad */
                $cantidad = (string) $item->cantidad_base;
                /** @var numeric-string $costoUnit */
                $costoUnit = $item->insumo !== null ? (string) $item->insumo->costo_unitario_promedio_mxn : '0.0000';
                $costoParcial = bcmul($cantidad, $costoUnit, 4);
                $costoTotalReceta = bcadd($costoTotalReceta, $costoParcial, 4);

                $itemsPayload[] = [
                    'insumo_id' => $item->insumo_id,
                    'insumo_nombre' => $item->insumo?->nombre,
                    'unidad_codigo' => $item->insumo?->unidadBase?->codigo,
                    'cantidad_base' => $cantidad,
                    'costo_unitario_mxn' => $costoUnit,
                    'costo_parcial_mxn' => $costoParcial,
                ];
            }
        }

        /** @var numeric-string $rendimiento */
        $rendimiento = $receta !== null ? (string) $receta->rendimiento_porciones : '1.0000';
        $costoPorcion = bccomp($rendimiento, '0.0000', 4) > 0
            ? bcdiv($costoTotalReceta, $rendimiento, 2)
            : '0.00';

        /** @var numeric-string $precioVenta */
        $precioVenta = (string) $producto->precio_base_mxn;
        $margenMxn = bcsub($precioVenta, $costoPorcion, 2);
        $margenPct = bccomp($precioVenta, '0.00', 2) > 0
            ? bcmul(bcdiv($margenMxn, $precioVenta, 4), '100', 2)
            : '0.00';

        return [
            'producto' => [
                'id' => $producto->id,
                'sku' => $producto->sku,
                'nombre' => $producto->nombre,
                'tipo' => $producto->tipo->value,
                'precio_base_mxn' => $precioVenta,
            ],
            'receta' => $receta !== null ? [
                'id' => $receta->id,
                'rendimiento_porciones' => $rendimiento,
                'activa' => $receta->activa,
                'notas' => $receta->notas,
            ] : null,
            'items' => $itemsPayload,
            'costeo' => [
                'costo_total_receta_mxn' => bcadd($costoTotalReceta, '0', 2),
                'costo_porcion_mxn' => $costoPorcion,
                'margen_estimado_mxn' => $margenMxn,
                'margen_porcentaje' => $margenPct,
            ],
            'links' => [
                'self' => route('api.v1.recetas.productos.show', ['producto' => $producto->id]),
                'guardar' => route('api.v1.recetas.productos.upsert', ['producto' => $producto->id]),
                'empaques' => route('api.v1.recetas.empaques.show', ['producto' => $producto->id]),
                'producto' => route('api.v1.catalogo.productos.show', ['producto' => $producto->id]),
            ],
        ];
    }

    private function ensurePermission(Request $request, string $permission): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can($permission)) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', "No tienes el permiso {$permission}.");
        }

        return $usuario;
    }
}
