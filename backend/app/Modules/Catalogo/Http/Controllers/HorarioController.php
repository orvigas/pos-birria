<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Http\Resources\HorarioResource;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Services\ResolverMenuVigenteService;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final readonly class HorarioController
{
    public function __construct(
        private ResolverMenuVigenteService $menuVigente,
    ) {}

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
                ->with(['dias', 'menus:id'])
                ->orderBy('nombre');

            if (! $incluirInactivos) {
                $query->activos();
            }

            $horarios = $query->get(['id', 'nombre', 'hora_inicio', 'hora_fin', 'activo', 'eliminado_en']);

            /** @var list<array<string, mixed>> $resolved */
            $resolved = HorarioResource::collection($horarios)->resolve($request);

            return $resolved;
        });

        // Recalcular vigencia en vivo y ordenar priorizando es_vigente_ahora primero y luego nombre
        $vigenteHorarioId = $this->menuVigente->resolver()['horario_id'];
        $horariosConVigencia = [];
        foreach ($items as $item) {
            $id = is_numeric($item['id'] ?? null) ? (int) $item['id'] : 0;
            $activo = (bool) ($item['activo'] ?? false);
            $item['es_vigente_ahora'] = $activo && $vigenteHorarioId !== null && $id === $vigenteHorarioId;
            $horariosConVigencia[] = $item;
        }

        usort($horariosConVigencia, static function (array $a, array $b): int {
            $aVig = (bool) ($a['es_vigente_ahora'] ?? false) ? 0 : 1;
            $bVig = (bool) ($b['es_vigente_ahora'] ?? false) ? 0 : 1;
            if ($aVig !== $bVig) {
                return $aVig <=> $bVig;
            }

            return strcmp((string) ($a['nombre'] ?? ''), (string) ($b['nombre'] ?? ''));
        });

        $payload = ['data' => array_values($horariosConVigencia)];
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

        /** @var array{nombre: string, hora_inicio: string, hora_fin: string, activo?: bool, dias: list<int>, menu_ids?: list<int>} $validated */
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'hora_fin' => ['required', 'date_format:H:i'],
            'activo' => ['nullable', 'boolean'],
            'dias' => ['required', 'array', 'min:1'],
            'dias.*' => ['integer', 'between:1,7'],
            'menu_ids' => ['nullable', 'array'],
            'menu_ids.*' => ['integer', Rule::exists(Menu::class, 'id')->whereNull('eliminado_en')],
        ]);

        $horaInicio = $validated['hora_inicio'].':00';
        $horaFin = $validated['hora_fin'].':00';
        $activo = (bool) ($validated['activo'] ?? true);
        /** @var list<int> $dias */
        $dias = array_values(array_unique(array_map('intval', $validated['dias'])));

        if ($horaInicio >= $horaFin) {
            throw new DomainProblemException(
                status: 422,
                errorCode: 'HORARIO_INVALIDO',
                detail: 'La hora de inicio debe ser anterior a la hora de fin.',
            );
        }

        $horario = DB::transaction(function () use ($validated, $horaInicio, $horaFin, $activo, $dias): Horario {
            $this->acquireOverlapLock();

            if ($activo) {
                $this->assertNoOverlap($horaInicio, $horaFin, $dias, null);
            }

            $h = Horario::query()->create([
                'nombre' => $validated['nombre'],
                'hora_inicio' => $horaInicio,
                'hora_fin' => $horaFin,
                'activo' => $activo,
            ]);

            foreach ($dias as $dia) {
                HorarioDia::query()->create(['horario_id' => $h->id, 'dia_semana' => $dia]);
            }

            if (isset($validated['menu_ids'])) {
                $h->menus()->sync($validated['menu_ids']);
            }

            return $h;
        });

        CatalogoCacheVersion::bump();

        return response()->json(['data' => new HorarioResource($horario->load(['dias', 'menus:id']))], 201);
    }

    public function update(Request $request, Horario $horario): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var array{nombre?: string, hora_inicio?: string, hora_fin?: string, activo?: bool, dias?: list<int>, menu_ids?: list<int>} $validated */
        $validated = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'hora_inicio' => ['sometimes', 'required', 'date_format:H:i'],
            'hora_fin' => ['sometimes', 'required', 'date_format:H:i'],
            'activo' => ['nullable', 'boolean'],
            'dias' => ['nullable', 'array', 'min:1'],
            'dias.*' => ['integer', 'between:1,7'],
            'menu_ids' => ['nullable', 'array'],
            'menu_ids.*' => ['integer', Rule::exists(Menu::class, 'id')->whereNull('eliminado_en')],
        ]);

        DB::transaction(function () use ($horario, $validated): void {
            $this->acquireOverlapLock();

            $horaInicioEfectiva = isset($validated['hora_inicio'])
                ? $validated['hora_inicio'].':00'
                : (string) $horario->hora_inicio;
            $horaFinEfectiva = isset($validated['hora_fin'])
                ? $validated['hora_fin'].':00'
                : (string) $horario->hora_fin;
            $activoEfectivo = array_key_exists('activo', $validated)
                ? (bool) $validated['activo']
                : $horario->activo;
            /** @var list<int> $diasEfectivos */
            $diasEfectivos = isset($validated['dias'])
                ? array_values(array_unique(array_map('intval', $validated['dias'])))
                : $horario->dias()->pluck('dia_semana')->map(static fn (mixed $d): int => (int) $d)->values()->all();

            if ($horaInicioEfectiva >= $horaFinEfectiva) {
                throw new DomainProblemException(
                    status: 422,
                    errorCode: 'HORARIO_INVALIDO',
                    detail: 'La hora de inicio debe ser anterior a la hora de fin.',
                );
            }

            if ($activoEfectivo && $diasEfectivos !== []) {
                $this->assertNoOverlap($horaInicioEfectiva, $horaFinEfectiva, $diasEfectivos, $horario->id);
            }

            $updates = [];
            if (isset($validated['nombre'])) {
                $updates['nombre'] = $validated['nombre'];
            }
            if (isset($validated['hora_inicio'])) {
                $updates['hora_inicio'] = $horaInicioEfectiva;
            }
            if (isset($validated['hora_fin'])) {
                $updates['hora_fin'] = $horaFinEfectiva;
            }
            if (array_key_exists('activo', $validated)) {
                $updates['activo'] = $activoEfectivo;
            }
            if ($updates !== []) {
                $horario->update($updates);
            }
            if (isset($validated['dias'])) {
                HorarioDia::query()->where('horario_id', $horario->id)->delete();
                foreach ($diasEfectivos as $dia) {
                    HorarioDia::query()->create(['horario_id' => $horario->id, 'dia_semana' => $dia]);
                }
            }
            if (isset($validated['menu_ids'])) {
                $horario->menus()->sync($validated['menu_ids']);
            }
        });

        CatalogoCacheVersion::bump();

        return response()->json(['data' => new HorarioResource($horario->refresh()->load(['dias', 'menus:id']))]);
    }

    public function destroy(Request $request, Horario $horario): JsonResponse
    {
        $this->ensureCanManage($request);

        $horario->delete();

        CatalogoCacheVersion::bump();

        return response()->json(null, 204);
    }

    private function acquireOverlapLock(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('catalogo.horarios.overlap')]);
        }
    }

    /**
     * @param  list<int>  $dias
     */
    private function assertNoOverlap(string $horaInicio, string $horaFin, array $dias, ?int $excludeHorarioId): void
    {
        $query = Horario::query()
            ->activos()
            ->whereHas('dias', static fn ($q) => $q->whereIn('dia_semana', $dias))
            ->where('hora_inicio', '<', $horaFin)
            ->where('hora_fin', '>', $horaInicio)
            ->with('dias');

        if ($excludeHorarioId !== null) {
            $query->where('id', '!=', $excludeHorarioId);
        }

        /** @var ?Horario $conflicto */
        $conflicto = $query->first();
        if ($conflicto !== null) {
            $inicioConf = substr((string) $conflicto->hora_inicio, 0, 5);
            $finConf = substr((string) $conflicto->hora_fin, 0, 5);

            throw new DomainProblemException(
                status: 422,
                errorCode: 'HORARIO_OVERLAP',
                detail: "El horario se traslapa con \"{$conflicto->nombre}\" ({$inicioConf}–{$finConf}). Ajusta las horas o días para evitar empalmes.",
            );
        }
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
