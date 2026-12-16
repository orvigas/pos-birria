<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class ModificadorController
{
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar modificadores.');
        }

        $items = Modificador::query()
            ->orderBy('nombre')
            ->get()
            ->map(static fn (Modificador $m): array => [
                'id' => $m->id,
                'nombre' => $m->nombre,
                'precio_extra_mxn' => (string) $m->precio_extra_mxn,
                'activo' => $m->activo,
            ])
            ->values()
            ->all();

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var array{nombre: string, precio_extra_mxn: string|int|float, activo?: bool} $validated */
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'precio_extra_mxn' => ['required', 'numeric', 'min:0'],
            'activo' => ['nullable', 'boolean'],
        ]);

        $mod = Modificador::query()->create([
            'nombre' => $validated['nombre'],
            'precio_extra_mxn' => bcadd((string) $validated['precio_extra_mxn'], '0', 2),
            'activo' => $validated['activo'] ?? true,
        ]);

        CatalogoCacheVersion::bump();

        return response()->json([
            'data' => [
                'id' => $mod->id,
                'nombre' => $mod->nombre,
                'precio_extra_mxn' => (string) $mod->precio_extra_mxn,
                'activo' => $mod->activo,
            ],
        ], 201);
    }

    public function update(Request $request, Modificador $modificador): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var array{nombre?: string, precio_extra_mxn?: string|int|float, activo?: bool} $validated */
        $validated = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'precio_extra_mxn' => ['sometimes', 'required', 'numeric', 'min:0'],
            'activo' => ['nullable', 'boolean'],
        ]);

        $updates = [];
        if (isset($validated['nombre'])) {
            $updates['nombre'] = $validated['nombre'];
        }
        if (array_key_exists('precio_extra_mxn', $validated)) {
            $updates['precio_extra_mxn'] = bcadd((string) $validated['precio_extra_mxn'], '0', 2);
        }
        if (array_key_exists('activo', $validated)) {
            $updates['activo'] = $validated['activo'];
        }
        if ($updates !== []) {
            $modificador->update($updates);
        }

        CatalogoCacheVersion::bump();

        return response()->json([
            'data' => [
                'id' => $modificador->id,
                'nombre' => $modificador->nombre,
                'precio_extra_mxn' => (string) $modificador->precio_extra_mxn,
                'activo' => $modificador->activo,
            ],
        ]);
    }

    public function destroy(Request $request, Modificador $modificador): Response
    {
        $this->ensureCanManage($request);
        $modificador->delete();
        CatalogoCacheVersion::bump();

        return response()->noContent();
    }

    private function ensureCanManage(Request $request): void
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.gestionar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para gestionar modificadores.');
        }
    }
}
