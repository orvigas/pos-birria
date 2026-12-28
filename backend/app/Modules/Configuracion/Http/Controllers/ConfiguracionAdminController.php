<?php

declare(strict_types=1);

namespace App\Modules\Configuracion\Http\Controllers;

use App\Modules\Configuracion\Enums\TipoParametro;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Models\ConfiguracionSeccion;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final readonly class ConfiguracionAdminController
{
    public function __construct(
        private ConfiguracionService $configuracion,
    ) {}

    /**
     * Devuelve solo las secciones activas que tienen al menos 1 parámetro activo,
     * ordenadas por orden_display (para renderizar bloques dinámicos en Admin).
     */
    public function bloques(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $secciones = ConfiguracionSeccion::query()
            ->where('activo', true)
            ->whereHas('parametros', static fn ($q) => $q->where('activo', true))
            ->orderBy('orden_display')
            ->orderBy('nombre')
            ->with([
                'parametros' => static fn ($q) => $q
                    ->where('activo', true)
                    ->orderBy('orden_display')
                    ->orderBy('etiqueta'),
            ])
            ->get();

        return response()->json([
            'data' => $secciones->map(static fn (ConfiguracionSeccion $s): array => [
                'id' => $s->id,
                'codigo' => $s->codigo,
                'nombre' => $s->nombre,
                'descripcion' => $s->descripcion,
                'orden_display' => $s->orden_display,
                'activo' => $s->activo,
                'parametros' => $s->parametros->map(static fn (ConfiguracionParametro $p): array => [
                    'id' => $p->id,
                    'seccion_id' => $p->seccion_id,
                    'llave' => $p->llave,
                    'etiqueta' => $p->etiqueta,
                    'descripcion' => $p->descripcion,
                    'tipo' => $p->tipo->value,
                    'valor' => $p->valor,
                    'valor_default' => $p->valor_default,
                    'es_publico' => $p->es_publico,
                    'requerido' => $p->requerido,
                    'orden_display' => $p->orden_display,
                    'activo' => $p->activo,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function seccionesIndex(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $secciones = ConfiguracionSeccion::query()
            ->withCount(['parametros' => static fn ($q) => $q->where('activo', true)])
            ->orderBy('orden_display')
            ->orderBy('nombre')
            ->get();

        return response()->json([
            'data' => $secciones->map(static fn (ConfiguracionSeccion $s): array => [
                'id' => $s->id,
                'codigo' => $s->codigo,
                'nombre' => $s->nombre,
                'descripcion' => $s->descripcion,
                'orden_display' => $s->orden_display,
                'activo' => $s->activo,
                'parametros_count' => (int) ($s->getAttribute('parametros_count') ?? 0),
            ])->values()->all(),
        ]);
    }

    public function seccionStore(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        /** @var array{codigo: string, nombre: string, descripcion?: ?string, orden_display?: int, activo?: bool} $validated */
        $validated = $request->validate([
            'codigo' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique(ConfiguracionSeccion::class, 'codigo')->whereNull('eliminado_en'),
            ],
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'orden_display' => ['sometimes', 'integer', 'min:0'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        $seccion = ConfiguracionSeccion::query()->create([
            'codigo' => $validated['codigo'],
            'nombre' => $validated['nombre'],
            'descripcion' => $validated['descripcion'] ?? null,
            'orden_display' => $validated['orden_display'] ?? 0,
            'activo' => $validated['activo'] ?? true,
        ]);

        $this->configuracion->invalidateCache(true);

        return response()->json(['data' => $seccion], 201);
    }

    public function seccionUpdate(Request $request, ConfiguracionSeccion $seccion): JsonResponse
    {
        $this->authorizeAdmin($request);

        /** @var array{nombre?: string, descripcion?: ?string, orden_display?: int, activo?: bool} $validated */
        $validated = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'orden_display' => ['sometimes', 'integer', 'min:0'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        $seccion->update($validated);
        $this->configuracion->invalidateCache(true);

        return response()->json(['data' => $seccion->fresh()]);
    }

    public function seccionDestroy(Request $request, ConfiguracionSeccion $seccion): JsonResponse
    {
        $this->authorizeAdmin($request);

        if ($seccion->parametros()->exists()) {
            throw new DomainProblemException(
                409,
                'SECCION_CON_PARAMETROS',
                'No se puede eliminar una sección que tiene parámetros asociados.',
            );
        }

        $seccion->delete();
        $this->configuracion->invalidateCache(true);

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function parametroStore(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        /** @var array{
         *     seccion_id: int,
         *     llave: string,
         *     etiqueta: string,
         *     descripcion?: ?string,
         *     tipo: string,
         *     valor?: ?string,
         *     valor_default?: ?string,
         *     es_publico?: bool,
         *     requerido?: bool,
         *     orden_display?: int,
         *     activo?: bool
         * } $validated
         */
        $validated = $request->validate([
            'seccion_id' => ['required', 'integer', Rule::exists(ConfiguracionSeccion::class, 'id')->whereNull('eliminado_en')],
            'llave' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9_.]+$/',
                Rule::unique(ConfiguracionParametro::class, 'llave')->whereNull('eliminado_en'),
            ],
            'etiqueta' => ['required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'tipo' => ['required', Rule::enum(TipoParametro::class)],
            'valor' => ['nullable', 'string', 'max:2000'],
            'valor_default' => ['nullable', 'string', 'max:2000'],
            'es_publico' => ['sometimes', 'boolean'],
            'requerido' => ['sometimes', 'boolean'],
            'orden_display' => ['sometimes', 'integer', 'min:0'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        $tipo = TipoParametro::from($validated['tipo']);
        $this->validateTypedValue($tipo, $validated['valor'] ?? null, (bool) ($validated['requerido'] ?? false), $validated['llave']);

        $param = ConfiguracionParametro::query()->create([
            'seccion_id' => $validated['seccion_id'],
            'llave' => $validated['llave'],
            'etiqueta' => $validated['etiqueta'],
            'descripcion' => $validated['descripcion'] ?? null,
            'tipo' => $tipo,
            'valor' => $validated['valor'] ?? ($validated['valor_default'] ?? null),
            'valor_default' => $validated['valor_default'] ?? null,
            'es_publico' => $validated['es_publico'] ?? false,
            'requerido' => $validated['requerido'] ?? false,
            'orden_display' => $validated['orden_display'] ?? 0,
            'activo' => $validated['activo'] ?? true,
        ]);

        $this->configuracion->invalidateCache($param->es_publico);

        return response()->json(['data' => $param], 201);
    }

    public function actualizarLote(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        /** @var array{parametros: list<array{llave: string, valor: ?string}>} $validated */
        $validated = $request->validate([
            'parametros' => ['required', 'array', 'min:1'],
            'parametros.*.llave' => ['required', 'string', 'max:120'],
            'parametros.*.valor' => ['nullable', 'string', 'max:2000'],
        ]);

        $affectsPublic = false;
        $updatedCount = 0;

        DB::transaction(function () use ($validated, &$affectsPublic, &$updatedCount): void {
            $llaves = array_map(static fn (array $row): string => $row['llave'], $validated['parametros']);
            $records = ConfiguracionParametro::query()
                ->whereIn('llave', $llaves)
                ->get()
                ->keyBy('llave');

            foreach ($validated['parametros'] as $entry) {
                /** @var ?ConfiguracionParametro $param */
                $param = $records->get($entry['llave']);
                if ($param === null) {
                    throw new DomainProblemException(404, 'PARAMETRO_NO_ENCONTRADO', "Parámetro '{$entry['llave']}' no existe.");
                }

                $valor = $entry['valor'] !== null ? trim($entry['valor']) : null;
                $this->validateTypedValue($param->tipo, $valor, $param->requerido, $param->llave);

                if ($param->valor !== $valor) {
                    $param->update(['valor' => $valor]);
                    $updatedCount++;
                    if ($param->es_publico) {
                        $affectsPublic = true;
                    }
                }
            }
        });

        $this->configuracion->invalidateCache($affectsPublic);

        return response()->json([
            'data' => [
                'actualizados' => $updatedCount,
            ],
        ]);
    }

    public function parametroDestroy(Request $request, ConfiguracionParametro $parametro): JsonResponse
    {
        $this->authorizeAdmin($request);

        $wasPublic = $parametro->es_publico;
        $parametro->delete();
        $this->configuracion->invalidateCache($wasPublic);

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function authorizeAdmin(Request $request): void
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('configuracion.gestionar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para administrar la configuración.');
        }
    }

    private function validateTypedValue(TipoParametro $tipo, ?string $valor, bool $requerido, string $llave): void
    {
        if ($valor === null || $valor === '') {
            if ($requerido) {
                throw new DomainProblemException(422, 'PARAMETRO_REQUERIDO', "El parámetro '{$llave}' es obligatorio.");
            }

            return;
        }

        $valid = match ($tipo) {
            TipoParametro::Integer => preg_match('/^-?\d+$/', $valor) === 1,
            TipoParametro::Decimal => is_numeric($valor),
            TipoParametro::Boolean => in_array(mb_strtolower($valor), ['1', '0', 'true', 'false'], true),
            TipoParametro::Email => filter_var($valor, FILTER_VALIDATE_EMAIL) !== false,
            TipoParametro::Url => filter_var($valor, FILTER_VALIDATE_URL) !== false
                && parse_url($valor, PHP_URL_SCHEME) === 'https',
            TipoParametro::Json => json_validate($valor),
            default => true,
        };

        if (! $valid) {
            throw new DomainProblemException(
                422,
                'VALOR_TIPO_INVALIDO',
                "El valor proporcionado para '{$llave}' no corresponde al tipo '{$tipo->value}'.",
            );
        }
    }
}
