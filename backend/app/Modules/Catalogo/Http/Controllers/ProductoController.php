<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Http\Resources\ProductoResource;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use App\Support\Http\PaginationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final readonly class ProductoController
{
    public function index(Request $request): JsonResponse
    {
        $this->ensureCanView($request);

        $perPage = PaginationHelper::resolvePerPage($request);

        $eliminados = $request->boolean('eliminados');
        if ($eliminados) {
            $this->ensureCanManage($request);
        }

        $query = $eliminados
            ? Producto::onlyTrashed()
                ->with(['categorias:id,nombre', 'modificadores:id,nombre,precio_extra_mxn', 'menus:id', 'imagenes', 'opcionEnGrupos'])
                ->orderByDesc('eliminado_en')
            : Producto::query()
                ->activos()
                ->with(['categorias:id,nombre', 'modificadores:id,nombre,precio_extra_mxn', 'menus:id', 'imagenes', 'opcionEnGrupos'])
                ->orderBy('nombre');

        $categoria = $request->query('categoria');
        if (is_string($categoria) && $categoria !== '') {
            $query->enCategoria($categoria);
        }

        $tipo = $request->query('tipo');
        if (is_string($tipo) && $tipo !== '') {
            $query->where('tipo', $tipo);
        }

        $busqueda = $request->query('q');
        if (is_string($busqueda) && $busqueda !== '') {
            $query->where('nombre', 'ilike', '%'.$busqueda.'%');
        }

        $paginator = $query->paginate($perPage);

        $links = [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = response()->json([
            'data' => ProductoResource::collection($paginator->items())->resolve($request),
            'links' => $links,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function show(Request $request, Producto $producto): JsonResponse
    {
        $this->ensureCanView($request);

        $producto->load([
            'categorias:id,nombre',
            'modificadores:id,nombre,precio_extra_mxn',
            'opcionEnGrupos',
            'componentesCombo' => fn ($q) => $q->select('catalogo.productos.id', 'catalogo.productos.nombre'),
            'gruposCombo' => fn ($q) => $q->orderBy('orden_display')->with([
                'opciones' => fn ($oq) => $oq->select('catalogo.productos.id', 'catalogo.productos.nombre', 'catalogo.productos.precio_base_mxn'),
            ]),
        ]);

        return response()->json([
            'data' => new ProductoResource($producto),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var array{
         *     sku?: ?string,
         *     codigo_barras?: ?string,
         *     nombre: string,
         *     descripcion?: ?string,
         *     tipo?: string,
         *     precio_base_mxn: string|int|float,
         *     tasa_iva?: string|int|float,
         *     activo?: bool,
         *     categoria_ids?: list<int>,
         *     menu_ids?: list<int>,
         *     modificador_ids?: list<int>,
         *     combo_grupo_ids?: list<int>|null
         * } $validated
         */
        $validated = $request->validate([
            'sku' => ['nullable', 'string', 'max:64'],
            'codigo_barras' => ['nullable', 'string', 'max:64'],
            'nombre' => ['required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'tipo' => ['nullable', Rule::in([TipoProducto::Simple->value, TipoProducto::Combo->value])],
            'precio_base_mxn' => ['required', 'numeric', 'min:0'],
            'tasa_iva' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'activo' => ['nullable', 'boolean'],
            'categoria_ids' => ['nullable', 'array'],
            'categoria_ids.*' => ['integer', Rule::exists(Categoria::class, 'id')->whereNull('eliminado_en')],
            'menu_ids' => ['nullable', 'array'],
            'menu_ids.*' => ['integer', Rule::exists(Menu::class, 'id')->whereNull('eliminado_en')],
            'modificador_ids' => ['nullable', 'array'],
            'modificador_ids.*' => ['integer', Rule::exists(Modificador::class, 'id')->whereNull('eliminado_en')],
            'combo_grupo_ids' => ['nullable', 'array'],
            'combo_grupo_ids.*' => ['integer', Rule::exists(ComboGrupo::class, 'id')],
        ]);

        $usuario = $this->usuario($request);

        $producto = DB::transaction(function () use ($validated, $usuario): Producto {
            $producto = Producto::query()->create([
                'sku' => $validated['sku'] ?? null,
                'codigo_barras' => $validated['codigo_barras'] ?? null,
                'nombre' => $validated['nombre'],
                'descripcion' => $validated['descripcion'] ?? null,
                'tipo' => $validated['tipo'] ?? TipoProducto::Simple->value,
                'precio_base_mxn' => bcadd((string) $validated['precio_base_mxn'], '0', 2),
                'tasa_iva' => isset($validated['tasa_iva']) ? bcadd((string) $validated['tasa_iva'], '0', 4) : '0.0000',
                'activo' => $validated['activo'] ?? true,
            ]);

            if (isset($validated['categoria_ids'])) {
                $producto->categorias()->sync($validated['categoria_ids']);
            }
            if (isset($validated['modificador_ids'])) {
                $producto->modificadores()->sync($validated['modificador_ids']);
            }
            if (isset($validated['menu_ids'])) {
                $syncMenus = [];
                foreach ($validated['menu_ids'] as $mid) {
                    $syncMenus[$mid] = ['activo' => true, 'orden_display' => 100];
                }
                $producto->menus()->sync($syncMenus);
            }
            if (isset($validated['combo_grupo_ids'])) {
                $this->sincronizarCombos($producto, $validated['combo_grupo_ids'], $usuario);
            }

            return $producto->load(['categorias:id,nombre', 'modificadores:id,nombre,precio_extra_mxn', 'opcionEnGrupos']);
        });

        CatalogoCacheVersion::bump();

        return response()
            ->json(['data' => new ProductoResource($producto)], 201)
            ->header('Location', route('api.v1.catalogo.productos.show', ['producto' => $producto->id]));
    }

    public function update(Request $request, Producto $producto): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var array{
         *     sku?: ?string,
         *     codigo_barras?: ?string,
         *     nombre?: string,
         *     descripcion?: ?string,
         *     precio_base_mxn?: string|int|float,
         *     tasa_iva?: string|int|float,
         *     activo?: bool,
         *     categoria_ids?: list<int>,
         *     menu_ids?: list<int>,
         *     modificador_ids?: list<int>,
         *     combo_grupo_ids?: list<int>|null
         * } $validated
         */
        $validated = $request->validate([
            'sku' => ['nullable', 'string', 'max:64'],
            'codigo_barras' => ['nullable', 'string', 'max:64'],
            'nombre' => ['sometimes', 'required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'precio_base_mxn' => ['sometimes', 'required', 'numeric', 'min:0'],
            'tasa_iva' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'activo' => ['nullable', 'boolean'],
            'categoria_ids' => ['nullable', 'array'],
            'categoria_ids.*' => ['integer', Rule::exists(Categoria::class, 'id')->whereNull('eliminado_en')],
            'menu_ids' => ['nullable', 'array'],
            'menu_ids.*' => ['integer', Rule::exists(Menu::class, 'id')->whereNull('eliminado_en')],
            'modificador_ids' => ['nullable', 'array'],
            'modificador_ids.*' => ['integer', Rule::exists(Modificador::class, 'id')->whereNull('eliminado_en')],
            'combo_grupo_ids' => ['nullable', 'array'],
            'combo_grupo_ids.*' => ['integer', Rule::exists(ComboGrupo::class, 'id')],
        ]);

        $usuario = $this->usuario($request);

        DB::transaction(function () use ($producto, $validated, $usuario): void {
            $updates = [];
            foreach (['sku', 'codigo_barras', 'nombre', 'descripcion', 'activo'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $updates[$field] = $validated[$field];
                }
            }
            if (array_key_exists('precio_base_mxn', $validated)) {
                $updates['precio_base_mxn'] = bcadd((string) $validated['precio_base_mxn'], '0', 2);
            }
            if (isset($validated['tasa_iva'])) {
                $updates['tasa_iva'] = bcadd((string) $validated['tasa_iva'], '0', 4);
            }
            if ($updates !== []) {
                $producto->update($updates);
            }
            if (array_key_exists('categoria_ids', $validated)) {
                $producto->categorias()->sync($validated['categoria_ids']);
            }
            if (array_key_exists('modificador_ids', $validated)) {
                $producto->modificadores()->sync($validated['modificador_ids']);
            }
            if (array_key_exists('menu_ids', $validated)) {
                $syncMenus = [];
                foreach ($validated['menu_ids'] as $mid) {
                    $syncMenus[$mid] = ['activo' => true, 'orden_display' => 100];
                }
                $producto->menus()->sync($syncMenus);
            }
            if (array_key_exists('combo_grupo_ids', $validated) && $validated['combo_grupo_ids'] !== null) {
                $this->sincronizarCombos($producto, $validated['combo_grupo_ids'], $usuario);
            }
            // El extra depende del precio y de si está activo: los combos deben volver a sincronizarse
            if ($producto->wasChanged(['precio_base_mxn', 'activo'])) {
                ComboGrupo::tocarCombos($producto->opcionEnGrupos()->pluck('catalogo.combo_grupos.id')->all());
            }
        });

        CatalogoCacheVersion::bump();
        $producto->load(['categorias:id,nombre', 'modificadores:id,nombre,precio_extra_mxn', 'opcionEnGrupos']);

        return response()->json(['data' => new ProductoResource($producto)]);
    }

    public function destroy(
        Request $request,
        Producto $producto,
        VerificarPinAutorizacionAction $verificarPin,
    ): Response {
        $this->ensureCanManage($request);

        if ($producto->sku === 'SYS-CUSTOM' || $producto->tipo === TipoProducto::Especial) {
            throw new DomainProblemException(
                409,
                'PRODUCTO_SISTEMA_PROTEGIDO',
                'El producto especial de sistema SYS-CUSTOM no puede eliminarse.',
            );
        }

        /** @var array{pin_autorizacion: string} $validated */
        $validated = $request->validate([
            'pin_autorizacion' => ['required', 'string', 'min:4', 'max:16'],
        ]);

        /** @var Usuario $usuario */
        $usuario = $request->user();
        $verificarPin->execute($usuario, $validated['pin_autorizacion'], 'eliminar_producto:'.$producto->id);

        $producto->delete();
        CatalogoCacheVersion::bump();

        return response()->noContent();
    }

    public function restore(Request $request, int $producto): JsonResponse
    {
        $this->ensureCanManage($request);

        /** @var Producto $eliminado */
        $eliminado = Producto::onlyTrashed()->findOrFail($producto);

        DB::transaction(static function () use ($eliminado): void {
            $eliminado->activo = true;
            $eliminado->restore();

            $now = now()->format('Y-m-d H:i:sP');

            $combosPorGrupo = DB::table('catalogo.combo_grupo_opciones')
                ->join('catalogo.combo_grupos', 'catalogo.combo_grupos.id', '=', 'catalogo.combo_grupo_opciones.combo_grupo_id')
                ->where('catalogo.combo_grupo_opciones.producto_id', $eliminado->id)
                ->pluck('catalogo.combo_grupos.combo_producto_id');

            $combosPorItem = DB::table('catalogo.combo_items')
                ->where('componente_producto_id', $eliminado->id)
                ->pluck('combo_producto_id');

            $comboIds = $combosPorGrupo->merge($combosPorItem)->unique()->values()->all();
            if ($comboIds !== []) {
                DB::table('catalogo.productos')
                    ->whereIn('id', $comboIds)
                    ->update(['actualizado_en' => $now]);
            }
        });

        CatalogoCacheVersion::bump();

        $eliminado->load(['categorias:id,nombre', 'modificadores:id,nombre,precio_extra_mxn', 'menus:id', 'imagenes', 'opcionEnGrupos']);

        return response()->json([
            'data' => new ProductoResource($eliminado),
        ]);
    }

    public function toggleAgotado(
        Request $request,
        Producto $producto,
        AuditContextResolver $contextResolver,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.productos.disponibilidad')) {
            throw new DomainProblemException(
                403,
                'PERMISO_DENEGADO',
                'No tienes permiso para cambiar la disponibilidad de productos.',
            );
        }

        /** @var array{agotado_hoy: bool} $validated */
        $validated = $request->validate([
            'agotado_hoy' => ['required', 'boolean'],
        ]);

        $agotadoHoy = $validated['agotado_hoy'];

        if ($producto->tipo === TipoProducto::Especial && $agotadoHoy) {
            throw new DomainProblemException(
                409,
                'PRODUCTO_SISTEMA_PROTEGIDO',
                'Los productos especiales de sistema no pueden marcarse como agotados.',
            );
        }

        DB::transaction(static function () use ($producto, $agotadoHoy, $usuario, $contextResolver): void {
            $producto->update([
                'agotado_hoy' => $agotadoHoy,
                'agotado_en' => $agotadoHoy ? now() : null,
            ]);

            $ctx = $contextResolver->resolve();
            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $usuario->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $ctx['terminal_id'],
                'modulo' => 'catalogo',
                'accion' => 'disponibilidad_producto',
                'paso' => $agotadoHoy ? 'marcar_agotado' : 'marcar_disponible',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'catalogo.productos',
                'entidad_id' => (string) $producto->id,
                'payload' => [
                    'producto_id' => $producto->id,
                    'nombre' => $producto->nombre,
                    'agotado_hoy' => $agotadoHoy,
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
            ]);
        });

        CatalogoCacheVersion::bump();

        return response()->json([
            'data' => new ProductoResource($producto),
        ]);
    }

    /** @param  list<int>  $grupoIds */
    private function sincronizarCombos(Producto $producto, array $grupoIds, Usuario $usuario): void
    {
        if ($grupoIds !== [] && $producto->tipo !== TipoProducto::Simple) {
            throw new DomainProblemException(422, 'COMBO_OPCION_INVALIDA', 'Solo un producto simple puede ser opción de un combo.');
        }

        // sync con ids conserva el extra manual de las opciones que ya existían
        $cambios = $producto->opcionEnGrupos()->sync($grupoIds);
        $afectados = [...$cambios['attached'], ...$cambios['detached']];
        if ($afectados === []) {
            return;
        }

        ComboGrupo::tocarCombos($afectados);
        $this->auditar($usuario, 'editar_opciones_combo', 'catalogo.productos', $producto->id, [
            'combo_grupo_ids' => $grupoIds,
        ]);
    }

    /** @param  array<string, mixed>  $payload */
    private function auditar(Usuario $usuario, string $accion, string $entidad, int $entidadId, array $payload): void
    {
        $ctx = app(AuditContextResolver::class)->resolve();
        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuario->id,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => 'catalogo',
            'accion' => $accion,
            'paso' => 'guardado',
            'estado' => EstadoAuditLog::Ok,
            'entidad' => $entidad,
            'entidad_id' => (string) $entidadId,
            'payload' => $payload,
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);
    }

    private function usuario(Request $request): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return $usuario;
    }

    private function ensureCanView(Request $request): void
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar el catálogo.');
        }
    }

    private function ensureCanManage(Request $request): void
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.gestionar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para gestionar el catálogo.');
        }
    }
}
