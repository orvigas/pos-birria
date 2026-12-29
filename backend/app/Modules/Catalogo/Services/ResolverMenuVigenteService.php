<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Services;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

final readonly class ResolverMenuVigenteService
{
    public const TZ = 'America/Mexico_City';

    private const OVERRIDE_CACHE_KEY = 'catalogo:menu_override';

    public function __construct(
        private AuditContextResolver $contextResolver,
    ) {}

    /**
     * Resuelve el menú y horario vigentes en `America/Mexico_City`.
     *
     * Prioridad:
     * 1) Override manual activo y no expirado.
     * 2) Regla automática (`Menu::vigentesEn($ahora)` sobre horarios activos no eliminados).
     *
     * @return array{
     *     modo: 'auto'|'manual',
     *     menu_ids: list<int>,
     *     horario_id: ?int,
     *     horario: ?Horario,
     *     override: ?array{modo: 'manual', menu_id: int, expira_en: ?string, usuario_id: ?int, actualizado_en: string},
     *     proximo_horario: ?Horario,
     *     proximo_menu_ids: list<int>
     * }
     */
    public function resolver(?CarbonInterface $ahora = null): array
    {
        $now = $this->normalizarAhora($ahora);
        $override = $this->obtenerOverride($now);
        $horarioVigente = $this->resolverHorarioVigente($now);

        if ($override !== null) {
            return [
                'modo' => 'manual',
                'menu_ids' => [$override['menu_id']],
                'horario_id' => $horarioVigente?->id,
                'horario' => $horarioVigente,
                'override' => $override,
                'proximo_horario' => null,
                'proximo_menu_ids' => [],
            ];
        }

        $menuIds = $horarioVigente !== null
            ? $horarioVigente->menus
                ->where('activo', true)
                ->sortBy([['orden_display', 'asc'], ['nombre', 'asc']])
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all()
            : [];

        if ($menuIds === []) {
            $menuIds = Menu::query()
                ->vigentesEn($now)
                ->orderBy('orden_display')
                ->orderBy('nombre')
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();
        }

        $proximoHorario = null;
        $proximoMenuIds = [];

        if ($menuIds === []) {
            $proximoHorario = $this->resolverProximoHorario($now);
            if ($proximoHorario !== null) {
                $proximoMenuIds = $proximoHorario->menus
                    ->where('activo', true)
                    ->sortBy([['orden_display', 'asc'], ['nombre', 'asc']])
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->values()
                    ->all();
            }
        }

        return [
            'modo' => 'auto',
            'menu_ids' => $menuIds,
            'horario_id' => $horarioVigente?->id,
            'horario' => $horarioVigente,
            'override' => null,
            'proximo_horario' => $proximoHorario,
            'proximo_menu_ids' => $proximoMenuIds,
        ];
    }

    /**
     * @return Collection<int, Menu>
     */
    public function menusVigentes(?CarbonInterface $ahora = null): Collection
    {
        $resuelto = $this->resolver($ahora);

        if ($resuelto['menu_ids'] === []) {
            return new Collection;
        }

        return Menu::query()
            ->where('activo', true)
            ->whereIn('id', $resuelto['menu_ids'])
            ->orderBy('orden_display')
            ->orderBy('nombre')
            ->get();
    }

    /**
     * @return ?array{modo: 'manual', menu_id: int, expira_en: ?string, usuario_id: ?int, actualizado_en: string}
     */
    public function obtenerOverride(?CarbonInterface $ahora = null): ?array
    {
        $raw = Cache::get(self::OVERRIDE_CACHE_KEY);
        if (! is_array($raw)) {
            return null;
        }

        if (($raw['modo'] ?? null) !== 'manual' || ! is_numeric($raw['menu_id'] ?? null)) {
            return null;
        }

        $now = $this->normalizarAhora($ahora);
        $expiraEnRaw = isset($raw['expira_en']) && is_string($raw['expira_en']) && $raw['expira_en'] !== ''
            ? $raw['expira_en']
            : null;

        if ($expiraEnRaw !== null) {
            $expira = CarbonImmutable::parse($expiraEnRaw)->setTimezone(self::TZ);
            if ($now->greaterThanOrEqualTo($expira)) {
                return null;
            }
        }

        $menuId = (int) $raw['menu_id'];
        if (! Menu::query()->where('id', $menuId)->where('activo', true)->exists()) {
            return null;
        }

        return [
            'modo' => 'manual',
            'menu_id' => $menuId,
            'expira_en' => $expiraEnRaw,
            'usuario_id' => is_numeric($raw['usuario_id'] ?? null) ? (int) $raw['usuario_id'] : null,
            'actualizado_en' => is_string($raw['actualizado_en'] ?? null)
                ? $raw['actualizado_en']
                : $now->toIso8601String(),
        ];
    }

    /**
     * @return array{modo: 'manual', menu_id: int, expira_en: ?string, usuario_id: ?int, actualizado_en: string}
     */
    public function establecerOverride(int $menuId, ?CarbonInterface $expiraEn, ?int $usuarioId): array
    {
        $anterior = Cache::get(self::OVERRIDE_CACHE_KEY);
        $ahora = CarbonImmutable::now(self::TZ);
        $expiraIso = $expiraEn !== null
            ? CarbonImmutable::instance($expiraEn)->setTimezone(self::TZ)->toIso8601String()
            : null;

        $payload = [
            'modo' => 'manual',
            'menu_id' => $menuId,
            'expira_en' => $expiraIso,
            'usuario_id' => $usuarioId,
            'actualizado_en' => $ahora->toIso8601String(),
        ];

        Cache::forever(self::OVERRIDE_CACHE_KEY, $payload);

        $this->registrarAuditoria(
            accion: 'menu_override_establecido',
            usuarioId: $usuarioId,
            antes: is_array($anterior) ? $anterior : null,
            despues: $payload,
        );

        CatalogoCacheVersion::bump();

        return $payload;
    }

    public function limpiarOverride(?int $usuarioId): void
    {
        $anterior = Cache::get(self::OVERRIDE_CACHE_KEY);

        Cache::forget(self::OVERRIDE_CACHE_KEY);

        $this->registrarAuditoria(
            accion: 'menu_override_limpiado',
            usuarioId: $usuarioId,
            antes: is_array($anterior) ? $anterior : null,
            despues: ['modo' => 'auto'],
        );

        CatalogoCacheVersion::bump();
    }

    public function esHorarioVigenteAhora(Horario $horario, ?CarbonInterface $ahora = null): bool
    {
        if (! $horario->activo || $horario->eliminado_en !== null) {
            return false;
        }

        $now = $this->normalizarAhora($ahora);
        $diaIso = $now->dayOfWeekIso;
        $diaAyerIso = $now->subDay()->dayOfWeekIso;
        $hora = $now->format('H:i:s');
        $inicio = (string) $horario->hora_inicio;
        $fin = (string) $horario->hora_fin;
        $cruzaMedianoche = $fin <= $inicio;

        $dias = $horario->relationLoaded('dias')
            ? $horario->dias->pluck('dia_semana')->map(static fn (mixed $d): int => (int) $d)->all()
            : $horario->dias()->pluck('dia_semana')->map(static fn (mixed $d): int => (int) $d)->all();

        if (! $cruzaMedianoche) {
            return in_array($diaIso, $dias, true) && $hora >= $inicio && $hora <= $fin;
        }

        return (in_array($diaIso, $dias, true) && $hora >= $inicio)
            || (in_array($diaAyerIso, $dias, true) && $hora <= $fin);
    }

    private function resolverHorarioVigente(CarbonImmutable $now): ?Horario
    {
        $diaIso = $now->dayOfWeekIso;
        $diaAyerIso = $now->subDay()->dayOfWeekIso;
        $hora = $now->format('H:i:s');

        $horarios = Horario::query()
            ->activos()
            ->whereHas('dias', static fn ($q) => $q->whereIn('dia_semana', [$diaIso, $diaAyerIso]))
            ->with(['dias', 'menus'])
            ->orderBy('hora_inicio')
            ->orderBy('id')
            ->get();

        foreach ($horarios as $horario) {
            if ($this->esHorarioVigenteAhora($horario, $now)) {
                return $horario;
            }
        }

        return null;
    }

    private function resolverProximoHorario(CarbonImmutable $now): ?Horario
    {
        $horarios = Horario::query()
            ->activos()
            ->whereHas('menus', static fn ($q) => $q->where('catalogo.menus.activo', true))
            ->with(['dias', 'menus'])
            ->orderBy('hora_inicio')
            ->orderBy('id')
            ->get();

        if ($horarios->isEmpty()) {
            return null;
        }

        $horaActual = $now->format('H:i:s');

        for ($offset = 0; $offset <= 7; $offset++) {
            $diaIso = $now->addDays($offset)->dayOfWeekIso;

            foreach ($horarios as $horario) {
                $aplicaDia = $horario->dias->contains('dia_semana', $diaIso);
                if (! $aplicaDia) {
                    continue;
                }

                if ($offset === 0 && (string) $horario->hora_inicio <= $horaActual) {
                    continue;
                }

                return $horario;
            }
        }

        return null;
    }

    private function normalizarAhora(?CarbonInterface $ahora): CarbonImmutable
    {
        if ($ahora === null) {
            return CarbonImmutable::now(self::TZ);
        }

        return CarbonImmutable::instance($ahora)->setTimezone(self::TZ);
    }

    /**
     * @param  ?array<string, mixed>  $antes
     * @param  ?array<string, mixed>  $despues
     */
    private function registrarAuditoria(string $accion, ?int $usuarioId, ?array $antes, ?array $despues): void
    {
        $ctx = $this->contextResolver->resolve();

        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuarioId ?? $ctx['usuario_id'],
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => 'catalogo',
            'accion' => $accion,
            'paso' => 'menu_override',
            'estado' => EstadoAuditLog::Info,
            'entidad' => 'catalogo.menu_override',
            'entidad_id' => 'global',
            'valores_anteriores' => $antes,
            'valores_nuevos' => $despues,
            'payload' => $despues ?? [],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);
    }
}
