<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\ComboGrupoOpcion;
use App\Modules\Catalogo\Models\ComboItem;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Imagen;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\MenuProducto;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\ProductoImagen;
use App\Modules\Catalogo\Services\ResolverMenuVigenteService;
use App\Modules\Catalogo\Services\ServicioEstadoService;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Configuracion\Services\ConfiguracionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

final readonly class CatalogoPublicoController
{
    public function __construct(
        private ConfiguracionService $configuracion,
        private ServicioEstadoService $servicioEstado,
        private ResolverMenuVigenteService $menuVigente,
    ) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        $version = CatalogoCacheVersion::current();
        $cacheKey = "catalogo:publico:v:{$version}";

        /** @var array<string, mixed> $payload */
        $payload = Cache::remember($cacheKey, now()->addMinutes(10), static function (): array {
            $menus = Menu::query()
                ->where('activo', true)
                ->orderBy('orden_display')
                ->orderBy('nombre')
                ->with([
                    'horarios' => static fn ($q) => $q->where('activo', true)->with('dias')->orderBy('hora_inicio'),
                    'productos' => static fn ($q) => $q
                        ->where('catalogo.productos.activo', true)
                        ->where('catalogo.productos.agotado_hoy', false)
                        ->where('catalogo.productos.tipo', '!=', TipoProducto::Especial->value)
                        ->wherePivot('activo', true)
                        ->orderBy('catalogo.menu_productos.orden_display')
                        ->with([
                            'categorias:id,nombre,orden_display',
                            'modificadores' => static fn ($mq) => $mq->where('activo', true),
                            'imagenes',
                            'componentesCombo',
                            'gruposCombo' => static fn ($gq) => $gq->orderBy('orden_display')->with([
                                'opciones' => static fn ($oq) => $oq
                                    ->where('catalogo.productos.activo', true)
                                    ->where('catalogo.productos.agotado_hoy', false),
                            ]),
                        ]),
                ])
                ->get();

            $promocionesMap = [];

            $menusFormateados = $menus->map(static function (Menu $menu) use (&$promocionesMap): array {
                $horarios = $menu->horarios->map(static fn (Horario $h): array => [
                    'id' => $h->id,
                    'nombre' => $h->nombre,
                    'hora_inicio' => substr((string) $h->hora_inicio, 0, 5),
                    'hora_fin' => substr((string) $h->hora_fin, 0, 5),
                    'dias' => $h->dias->map(static fn (HorarioDia $d): int => $d->dia_semana)->sort()->values()->all(),
                ])->values()->all();

                $productos = $menu->productos->map(static function (Producto $p) use ($menu, &$promocionesMap): array {
                    /** @var MenuProducto $menuPivot */
                    $menuPivot = $p->pivot;
                    $precioEfectivo = $menuPivot->precio_menu_mxn !== null
                        ? (string) $menuPivot->precio_menu_mxn
                        : (string) $p->precio_base_mxn;

                    $imagenes = $p->imagenes->map(static function (Imagen $img): array {
                        /** @var ProductoImagen $imgPivot */
                        $imgPivot = $img->pivot;

                        return [
                            'id' => $img->id,
                            'url' => $img->urlPublica(),
                            'texto_alternativo' => $img->texto_alternativo ?? '',
                            'es_principal' => $imgPivot->es_principal,
                            'orden_display' => $imgPivot->orden_display,
                        ];
                    })->values()->all();

                    $categorias = $p->categorias->map(static fn ($c): array => [
                        'id' => $c->id,
                        'nombre' => $c->nombre,
                    ])->values()->all();

                    $esPromocion = $p->tipo === TipoProducto::Combo
                        || $p->categorias->contains(static fn ($c): bool => mb_strtolower($c->nombre) === 'promociones');

                    $item = [
                        'id' => $p->id,
                        'sku' => $p->sku,
                        'nombre' => $p->nombre,
                        'descripcion' => $p->descripcion,
                        'tipo' => $p->tipo->value,
                        'precio_mxn' => $precioEfectivo,
                        'categorias' => $categorias,
                        'modificadores' => $p->modificadores->map(static fn ($m): array => [
                            'id' => $m->id,
                            'nombre' => $m->nombre,
                            'precio_extra_mxn' => (string) $m->precio_extra_mxn,
                        ])->values()->all(),
                        'combo_items' => $p->componentesCombo->map(static function (Producto $comp): array {
                            /** @var ComboItem $cp */
                            $cp = $comp->pivot;

                            return [
                                'nombre' => $comp->nombre,
                                'cantidad' => $cp->cantidad,
                            ];
                        })->values()->all(),
                        'combo_grupos' => $p->gruposCombo->map(static fn (ComboGrupo $g): array => [
                            'nombre' => $g->nombre,
                            'cantidad_requerida' => $g->cantidad_requerida,
                            'opciones' => $g->opciones->map(static function (Producto $op): array {
                                /** @var ComboGrupoOpcion $opPivot */
                                $opPivot = $op->pivot;

                                return [
                                    'nombre' => $op->nombre,
                                    'precio_extra_mxn' => (string) $opPivot->precio_extra_mxn,
                                ];
                            })->values()->all(),
                        ])->values()->all(),
                        'imagen_principal' => $imagenes[0] ?? null,
                        'imagenes' => $imagenes,
                    ];

                    if ($esPromocion) {
                        if (! isset($promocionesMap[$p->id])) {
                            $promocionesMap[$p->id] = [...$item, 'menus' => []];
                        }
                        $promocionesMap[$p->id]['menus'][] = $menu->nombre;
                    }

                    return $item;
                })->values()->all();

                return [
                    'id' => $menu->id,
                    'nombre' => $menu->nombre,
                    'descripcion' => $menu->descripcion,
                    'orden_display' => $menu->orden_display,
                    'horarios' => $horarios,
                    'productos' => $productos,
                ];
            })->values()->all();

            return [
                'menus' => $menusFormateados,
                'promociones' => array_values($promocionesMap),
            ];
        });

        $resuelto = $this->menuVigente->resolver();
        $payload['catalogo_version'] = $version;
        $payload['menu_vigente_ids'] = $resuelto['menu_ids'];
        $payload['override_activo'] = $resuelto['override'] !== null;
        $payload['configuracion'] = $this->configuracion->publicMap();
        $payload['estado_servicio'] = $this->servicioEstado->estadoHoy();

        $hash = substr(sha1((string) json_encode($payload, JSON_THROW_ON_ERROR)), 0, 16);
        $etag = "W/\"pub-v{$version}-{$hash}\"";
        $headers = [
            'ETag' => $etag,
            'Cache-Control' => 'public, max-age=15, stale-while-revalidate=30',
            'Vary' => 'Accept',
        ];

        $ifNoneMatch = trim((string) $request->header('If-None-Match', ''));
        if ($ifNoneMatch === $etag || $ifNoneMatch === substr($etag, 2)) {
            return response('', 304)->withHeaders($headers);
        }

        return response()->json(['data' => $payload])->withHeaders($headers);
    }
}
