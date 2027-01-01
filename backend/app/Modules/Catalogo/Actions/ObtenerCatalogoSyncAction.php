<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Actions;

use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\ComboGrupoOpcion;
use App\Modules\Catalogo\Models\ComboItem;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\MenuProducto;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Services\ResolverMenuVigenteService;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

final readonly class ObtenerCatalogoSyncAction
{
    public function __construct(
        private ResolverMenuVigenteService $menuVigente,
    ) {}

    /** @return array<string, mixed> */
    public function execute(?CarbonInterface $since = null): array
    {
        $version = CatalogoCacheVersion::current();

        if ($since === null) {
            $cacheKey = "catalogo:sync:full:v:{$version}";

            /** @var array<string, mixed> $snapshot */
            $snapshot = Cache::remember($cacheKey, now()->addMinutes(10), fn (): array => $this->buildPayload($version, null));
        } else {
            $snapshot = $this->buildPayload($version, $since);
        }

        $resuelto = $this->menuVigente->resolver();
        $horarioVigenteId = $resuelto['horario_id'];

        $snapshot['catalogo_version'] = $version;
        $snapshot['menu_vigente_ids'] = $resuelto['menu_ids'];
        $snapshot['horario_vigente_id'] = $horarioVigenteId;
        $snapshot['override_activo'] = $resuelto['override'] !== null;

        if (isset($snapshot['horarios']) && is_array($snapshot['horarios'])) {
            /** @var list<array<string, mixed>> $horarios */
            $horarios = [];
            foreach ($snapshot['horarios'] as $h) {
                if (! is_array($h)) {
                    continue;
                }
                $hId = is_numeric($h['id'] ?? null) ? (int) $h['id'] : 0;
                $h['es_vigente_ahora'] = $horarioVigenteId !== null && $hId === $horarioVigenteId;
                $horarios[] = $h;
            }

            usort($horarios, static function (array $a, array $b): int {
                $aVig = (bool) ($a['es_vigente_ahora'] ?? false) ? 0 : 1;
                $bVig = (bool) ($b['es_vigente_ahora'] ?? false) ? 0 : 1;
                if ($aVig !== $bVig) {
                    return $aVig <=> $bVig;
                }

                return strcmp((string) ($a['nombre'] ?? ''), (string) ($b['nombre'] ?? ''));
            });

            $snapshot['horarios'] = $horarios;
        }

        return $snapshot;
    }

    /** @return array<string, mixed> */
    private function buildPayload(int $version, ?CarbonInterface $since): array
    {
        $horariosQuery = Horario::query()->activos()->with(['dias', 'menus:id'])->orderBy('nombre');
        $menusQuery = Menu::query()
            ->activos()
            ->with(['productos' => fn ($q) => $q->select('catalogo.productos.id')])
            ->orderBy('orden_display')
            ->orderBy('nombre');
        $categoriasQuery = Categoria::query()->activas()->ordenados();
        $modificadoresQuery = Modificador::query()->activos()->orderBy('nombre');
        $productosQuery = Producto::query()
            ->activos()
            ->with([
                'categorias:id',
                'modificadores:id',
                'componentesCombo' => fn ($q) => $q->select('catalogo.productos.id', 'catalogo.productos.nombre'),
                'gruposCombo' => fn ($q) => $q->orderBy('orden_display')->with([
                    'opciones' => fn ($oq) => $oq->where('catalogo.productos.activo', true)
                        ->select('catalogo.productos.id', 'catalogo.productos.nombre', 'catalogo.productos.agotado_hoy', 'catalogo.productos.precio_base_mxn'),
                ]),
            ])
            ->orderBy('nombre');

        if ($since !== null) {
            $horariosQuery->where('actualizado_en', '>=', $since);
            $menusQuery->where('actualizado_en', '>=', $since);
            $categoriasQuery->where('actualizado_en', '>=', $since);
            $modificadoresQuery->where('actualizado_en', '>=', $since);
            $productosQuery->where('actualizado_en', '>=', $since);
        }

        $horarios = $horariosQuery->get()->map(static fn (Horario $h): array => [
            'id' => $h->id,
            'nombre' => $h->nombre,
            'hora_inicio' => $h->hora_inicio,
            'hora_fin' => $h->hora_fin,
            'dias' => $h->dias->map(static fn (HorarioDia $d): int => $d->dia_semana)->sort()->values()->all(),
            'menu_ids' => $h->menus->pluck('id')->values()->all(),
        ])->all();

        $menus = $menusQuery->get()->map(static fn (Menu $m): array => [
            'id' => $m->id,
            'nombre' => $m->nombre,
            'descripcion' => $m->descripcion,
            'orden_display' => (int) $m->orden_display,
            'productos' => $m->productos->map(static function (Producto $p): array {
                /** @var MenuProducto $pivot */
                $pivot = $p->pivot;

                return [
                    'producto_id' => $p->id,
                    'precio_menu_mxn' => $pivot->precio_menu_mxn,
                    'orden_display' => $pivot->orden_display,
                    'activo' => $pivot->activo,
                ];
            })->values()->all(),
        ])->all();

        $categorias = $categoriasQuery->get()->map(static fn (Categoria $c): array => [
            'id' => $c->id,
            'nombre' => $c->nombre,
            'orden_display' => $c->orden_display,
        ])->all();

        $modificadores = $modificadoresQuery->get()->map(static fn (Modificador $mod): array => [
            'id' => $mod->id,
            'nombre' => $mod->nombre,
            'precio_extra_mxn' => $mod->precio_extra_mxn,
        ])->all();

        $productos = $productosQuery->get()->map(static fn (Producto $p): array => [
            'id' => $p->id,
            'sku' => $p->sku,
            'nombre' => $p->nombre,
            'descripcion' => $p->descripcion,
            'tipo' => $p->tipo->value,
            'precio_base_mxn' => $p->precio_base_mxn,
            'tasa_iva' => $p->tasa_iva,
            'agotado_hoy' => (bool) $p->agotado_hoy,
            'categoria_ids' => $p->categorias->pluck('id')->values()->all(),
            'modificador_ids' => $p->modificadores->pluck('id')->values()->all(),
            'combo_items' => $p->componentesCombo->map(static function (Producto $comp): array {
                /** @var ComboItem $pivot */
                $pivot = $comp->pivot;

                return [
                    'componente_producto_id' => $comp->id,
                    'nombre' => $comp->nombre,
                    'cantidad' => $pivot->cantidad,
                ];
            })->values()->all(),
            'combo_grupos' => $p->gruposCombo->map(static fn (ComboGrupo $g): array => [
                'id' => $g->id,
                'nombre' => $g->nombre,
                'cantidad_requerida' => $g->cantidad_requerida,
                'orden_display' => $g->orden_display,
                'opciones' => $g->opciones->map(static function (Producto $op) use ($g): array {
                    /** @var ComboGrupoOpcion $pivot */
                    $pivot = $op->pivot;

                    return [
                        'producto_id' => $op->id,
                        'nombre' => $op->nombre,
                        'precio_extra_mxn' => $g->extraDe($op),
                        'activo' => $pivot->activo,
                        'agotado_hoy' => (bool) $op->agotado_hoy,
                    ];
                })->values()->all(),
            ])->values()->all(),
        ])->all();

        $payload = [
            'mode' => $since === null ? 'full' : 'delta',
            'sync_version' => $version,
            'synced_at' => now()->toIso8601String(),
            'horarios' => $horarios,
            'menus' => $menus,
            'categorias' => $categorias,
            'productos' => $productos,
            'modificadores' => $modificadores,
        ];

        if ($since !== null) {
            $payload['eliminados'] = [
                'horarios' => Horario::onlyTrashed()->where('eliminado_en', '>=', $since)->pluck('id')->values()->all(),
                'menus' => Menu::onlyTrashed()->where('eliminado_en', '>=', $since)->pluck('id')->values()->all(),
                'categorias' => Categoria::onlyTrashed()->where('eliminado_en', '>=', $since)->pluck('id')->values()->all(),
                'productos' => Producto::onlyTrashed()->where('eliminado_en', '>=', $since)->pluck('id')->values()->all(),
                'modificadores' => Modificador::onlyTrashed()->where('eliminado_en', '>=', $since)->pluck('id')->values()->all(),
            ];
        }

        return $payload;
    }
}
