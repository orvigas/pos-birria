<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\ReglaUpsell;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Models\WhatsappUpsellEvento;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class ReglaUpsellController
{
    private const RELACIONES = ['productoOrigen:id,nombre', 'categoriaOrigen:id,nombre', 'productoSugerido:id,nombre', 'exclusiones:id'];

    public function index(Request $request): JsonResponse
    {
        $this->autorizar($request, 'catalogo.ver');

        $reglas = ReglaUpsell::query()->with(self::RELACIONES)->orderBy('prioridad')->orderBy('id')->get();

        $totales = WhatsappUpsellEvento::query()
            ->where('creado_en', '>=', now()->subDays(30)->toIso8601String())
            ->selectRaw("count(*) as ofrecidas, count(*) filter (where respuesta = 'aceptada') as aceptadas, count(*) filter (where respuesta = 'aceptada' and orden_id is not null) as en_orden")
            ->toBase()
            ->first();
        $ofrecidas = (int) ($totales->ofrecidas ?? 0);
        $aceptadas = (int) ($totales->aceptadas ?? 0);

        return response()->json([
            'data' => $reglas->map($this->presentar(...))->values()->all(),
            'meta' => ['conversion_30d' => [
                'ofrecidas' => $ofrecidas,
                'aceptadas' => $aceptadas,
                'en_orden' => (int) ($totales->en_orden ?? 0),
                'tasa_pct' => $ofrecidas > 0 ? round($aceptadas * 100 / $ofrecidas, 1) : 0,
            ]],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->autorizar($request, 'catalogo.gestionar');

        return response()->json(['data' => $this->presentar($this->guardar($request, new ReglaUpsell))], 201);
    }

    public function update(Request $request, ReglaUpsell $regla): JsonResponse
    {
        $this->autorizar($request, 'catalogo.gestionar');

        return response()->json(['data' => $this->presentar($this->guardar($request, $regla))]);
    }

    public function destroy(Request $request, ReglaUpsell $regla): Response
    {
        $this->autorizar($request, 'catalogo.gestionar');
        $regla->delete();

        return response()->noContent();
    }

    private function guardar(Request $request, ReglaUpsell $regla): ReglaUpsell
    {
        $requerido = $regla->exists ? 'sometimes' : 'required';
        $producto = Rule::exists(Producto::class, 'id');

        $validated = $request->validate([
            'producto_origen_id' => ['nullable', 'integer', $producto],
            'categoria_origen_id' => ['nullable', 'integer', 'exists:pgsql.catalogo.categorias,id'],
            'producto_sugerido_id' => [$requerido, 'integer', $producto],
            'mensaje_corto' => [$requerido, 'string', 'max:200'],
            'prioridad' => [$requerido, 'integer', 'min:0', 'max:999'],
            'activo' => ['sometimes', 'boolean'],
            'exclusion_ids' => ['sometimes', 'array'],
            'exclusion_ids.*' => ['integer', 'distinct', $producto],
        ]);

        $regla->fill(collect($validated)->except('exclusion_ids')->all());

        if (($regla->producto_origen_id === null) === ($regla->categoria_origen_id === null)) {
            throw ValidationException::withMessages(['producto_origen_id' => 'Indica exactamente un origen: producto o categoría.']);
        }
        $tipo = Producto::query()->find($regla->producto_sugerido_id)?->tipo;
        if ($tipo !== TipoProducto::Simple) {
            throw ValidationException::withMessages(['producto_sugerido_id' => 'Solo se pueden sugerir productos simples.']);
        }

        DB::transaction(function () use ($regla, $validated): void {
            $regla->save();
            if (array_key_exists('exclusion_ids', $validated)) {
                $regla->exclusiones()->sync($validated['exclusion_ids']);
            }
        });

        return $regla->refresh();
    }

    /** @return array<string, mixed> */
    private function presentar(ReglaUpsell $regla): array
    {
        $regla->loadMissing(self::RELACIONES);

        return [
            'id' => $regla->id,
            'producto_origen' => $regla->productoOrigen?->only(['id', 'nombre']),
            'categoria_origen' => $regla->categoriaOrigen?->only(['id', 'nombre']),
            'producto_sugerido' => $regla->productoSugerido?->only(['id', 'nombre']),
            'mensaje_corto' => $regla->mensaje_corto,
            'prioridad' => $regla->prioridad,
            'activo' => $regla->activo,
            'exclusion_ids' => $regla->exclusiones->pluck('id')->values()->all(),
        ];
    }

    private function autorizar(Request $request, string $permiso): void
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can($permiso)) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para las reglas de venta sugerida.');
        }
    }
}
