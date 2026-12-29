<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Services\ResolverMenuVigenteService;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

final readonly class CatalogoAdminControlController
{
    public function __construct(
        private ResolverMenuVigenteService $menuVigente,
    ) {}

    public function showOverride(): JsonResponse
    {
        $resuelto = $this->menuVigente->resolver();

        return response()->json([
            'data' => [
                'modo' => $resuelto['modo'],
                'menu_vigente_ids' => $resuelto['menu_ids'],
                'horario_vigente_id' => $resuelto['horario_id'],
                'override' => $resuelto['override'],
                'catalogo_version' => CatalogoCacheVersion::current(),
            ],
        ])->header('Cache-Control', 'private, no-cache');
    }

    public function updateOverride(Request $request): JsonResponse
    {
        /** @var array{modo: 'auto'|'manual', menu_id?: ?int, expira_en?: ?string} $validated */
        $validated = $request->validate([
            'modo' => ['required', Rule::in(['auto', 'manual'])],
            'menu_id' => [
                'required_if:modo,manual',
                'nullable',
                'integer',
                Rule::exists(Menu::class, 'id')->whereNull('eliminado_en')->where('activo', true),
            ],
            'expira_en' => ['nullable', 'date'],
        ]);

        /** @var ?Usuario $usuario */
        $usuario = $request->user();

        if ($validated['modo'] === 'auto') {
            $this->menuVigente->limpiarOverride($usuario?->id);
        } else {
            $expiraEn = isset($validated['expira_en']) && is_string($validated['expira_en']) && $validated['expira_en'] !== ''
                ? CarbonImmutable::parse($validated['expira_en'])->setTimezone(ResolverMenuVigenteService::TZ)
                : null;

            $this->menuVigente->establecerOverride(
                menuId: (int) $validated['menu_id'],
                expiraEn: $expiraEn,
                usuarioId: $usuario?->id,
            );
        }

        $resuelto = $this->menuVigente->resolver();

        return response()->json([
            'data' => [
                'modo' => $resuelto['modo'],
                'menu_vigente_ids' => $resuelto['menu_ids'],
                'horario_vigente_id' => $resuelto['horario_id'],
                'override' => $resuelto['override'],
                'catalogo_version' => CatalogoCacheVersion::current(),
            ],
        ]);
    }

    public function invalidarCache(): JsonResponse
    {
        $anterior = CatalogoCacheVersion::current();
        $nueva = CatalogoCacheVersion::bump();

        Cache::forget("catalogo:publico:v:{$anterior}");
        Cache::forget("catalogo:sync:full:v:{$anterior}");
        Cache::forget("catalogo:horarios:v:{$anterior}");
        Cache::forget("catalogo:horarios:all:v:{$anterior}");
        Cache::forget("catalogo:publico:v:{$nueva}");
        Cache::forget("catalogo:sync:full:v:{$nueva}");

        $resuelto = $this->menuVigente->resolver();

        return response()->json([
            'data' => [
                'catalogo_version' => $nueva,
                'menu_vigente_ids' => $resuelto['menu_ids'],
                'override' => $resuelto['override'],
            ],
        ]);
    }
}
