<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Http\Resources\HorarioResource;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class HorarioController
{
    public function index(Request $request): JsonResponse
    {
        $version = CatalogoCacheVersion::current();
        $incluirInactivos = $request->boolean('incluir_inactivos');
        $cacheKey = $incluirInactivos
            ? "catalogo:horarios:all:v:{$version}"
            : "catalogo:horarios:v:{$version}";

        // Solo se cachea un array plano (serializable_classes => false en Laravel 13)
        /** @var list<array<string, mixed>> $items */
        $items = Cache::remember($cacheKey, now()->addMinutes(10), static function () use ($request, $incluirInactivos): array {
            $query = Horario::query()
                ->with('dias')
                ->orderBy('nombre');

            if (! $incluirInactivos) {
                $query->activos();
            }

            $horarios = $query->get(['id', 'nombre', 'hora_inicio', 'hora_fin', 'activo']);

            /** @var list<array<string, mixed>> $resolved */
            $resolved = HorarioResource::collection($horarios)->resolve($request);

            return $resolved;
        });

        $payload = ['data' => $items];
        $hash = substr(sha1((string) json_encode($payload)), 0, 16);
        $etag = "v{$version}-{$hash}";

        $response = response()->json($payload);
        $response->setEtag($etag, weak: true);
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->headers->set('Vary', 'Authorization, Accept');

        if ($response->isNotModified($request)) {
            return $response;
        }

        return $response;
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var array{nombre: string, hora_inicio: string, hora_fin: string, activo?: bool, dias: list<int>} $validated */
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'hora_fin' => ['required', 'date_format:H:i'],
            'activo' => ['nullable', 'boolean'],
            'dias' => ['required', 'array', 'min:1'],
            'dias.*' => ['integer', 'between:1,7'],
        ]);

        $horario = DB::transaction(static function () use ($validated): Horario {
            $h = Horario::query()->create([
                'nombre' => $validated['nombre'],
                'hora_inicio' => $validated['hora_inicio'].':00',
                'hora_fin' => $validated['hora_fin'].':00',
                'activo' => $validated['activo'] ?? true,
            ]);
            foreach (array_unique($validated['dias']) as $dia) {
                HorarioDia::query()->create(['horario_id' => $h->id, 'dia_semana' => $dia]);
            }

            return $h;
        });

        CatalogoCacheVersion::bump();

        return response()->json(['data' => new HorarioResource($horario->load('dias'))], 201);
    }

    public function update(Request $request, Horario $horario): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var array{nombre?: string, hora_inicio?: string, hora_fin?: string, activo?: bool, dias?: list<int>} $validated */
        $validated = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'hora_inicio' => ['sometimes', 'required', 'date_format:H:i'],
            'hora_fin' => ['sometimes', 'required', 'date_format:H:i'],
            'activo' => ['nullable', 'boolean'],
            'dias' => ['nullable', 'array', 'min:1'],
            'dias.*' => ['integer', 'between:1,7'],
        ]);

        DB::transaction(static function () use ($horario, $validated): void {
            $updates = [];
            if (isset($validated['nombre'])) {
                $updates['nombre'] = $validated['nombre'];
            }
            if (isset($validated['hora_inicio'])) {
                $updates['hora_inicio'] = $validated['hora_inicio'].':00';
            }
            if (isset($validated['hora_fin'])) {
                $updates['hora_fin'] = $validated['hora_fin'].':00';
            }
            if (array_key_exists('activo', $validated)) {
                $updates['activo'] = $validated['activo'];
            }
            if ($updates !== []) {
                $horario->update($updates);
            }
            if (isset($validated['dias'])) {
                HorarioDia::query()->where('horario_id', $horario->id)->delete();
                foreach (array_unique($validated['dias']) as $dia) {
                    HorarioDia::query()->create(['horario_id' => $horario->id, 'dia_semana' => $dia]);
                }
            }
        });

        CatalogoCacheVersion::bump();

        return response()->json(['data' => new HorarioResource($horario->refresh()->load('dias'))]);
    }

    private function ensureCanManage(Request $request): void
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.gestionar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para gestionar horarios.');
        }
    }
}
