<?php

declare(strict_types=1);

namespace App\Modules\Marketing\Http\Controllers;

use App\Modules\Marketing\Models\CampanaPromocional;
use App\Modules\Marketing\Models\Cupon;
use App\Modules\Marketing\Services\CuponService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final readonly class MarketingAdminController
{
    public function __construct(
        private CuponService $cuponService,
    ) {}

    public function indexCampanas(): JsonResponse
    {
        $campanas = CampanaPromocional::query()
            ->with('productoRegalo:id,nombre,precio_base_mxn')
            ->withCount([
                'cupones as cupones_emitidos' => static fn ($q) => $q->where('estado', Cupon::ESTADO_EMITIDO),
                'cupones as cupones_reservados' => static fn ($q) => $q->where('estado', Cupon::ESTADO_RESERVADO),
                'cupones as cupones_canjeados' => static fn ($q) => $q->where('estado', Cupon::ESTADO_CANJEADO),
            ])
            ->orderBy('id')
            ->get()
            ->map(static fn (CampanaPromocional $c): array => [
                'id' => $c->id,
                'codigo' => $c->codigo,
                'nombre' => $c->nombre,
                'tipo' => $c->tipo,
                'descripcion' => $c->descripcion,
                'producto_regalo_id' => $c->producto_regalo_id,
                'producto_regalo_nombre' => $c->productoRegalo->nombre,
                'producto_regalo_precio_mxn' => (string) $c->productoRegalo->precio_base_mxn,
                'consumo_minimo_entre_semana_mxn' => (string) $c->consumo_minimo_entre_semana_mxn,
                'consumo_minimo_fin_semana_mxn' => (string) $c->consumo_minimo_fin_semana_mxn,
                'vigencia_dias_cupon' => $c->vigencia_dias_cupon,
                'tope_canjes' => $c->tope_canjes,
                'canjes_realizados' => $c->canjes_realizados,
                'tope_mensual_por_cliente' => $c->tope_mensual_por_cliente,
                'activo' => $c->activo,
                'inicia_en' => $c->inicia_en?->toIso8601String(),
                'termina_en' => $c->termina_en?->toIso8601String(),
                'metricas' => [
                    'emitidos' => (int) ($c->cupones_emitidos ?? 0),
                    'reservados' => (int) ($c->cupones_reservados ?? 0),
                    'canjeados' => (int) ($c->cupones_canjeados ?? 0),
                ],
            ])
            ->values();

        return response()->json(['data' => $campanas])->header('Cache-Control', 'no-store');
    }

    public function storeCampana(Request $request): JsonResponse
    {
        /** @var array{
         *     codigo?: ?string,
         *     nombre: string,
         *     tipo: string,
         *     descripcion?: ?string,
         *     producto_regalo_id: int,
         *     consumo_minimo_entre_semana_mxn?: float|string,
         *     consumo_minimo_fin_semana_mxn?: float|string,
         *     vigencia_dias_cupon?: int,
         *     tope_canjes?: ?int,
         *     tope_mensual_por_cliente?: ?int,
         *     activo?: bool,
         *     inicia_en?: ?string,
         *     termina_en?: ?string
         * } $validated
         */
        $validated = $request->validate([
            'codigo' => ['nullable', 'string', 'max:60', Rule::unique('pgsql.marketing.campanas_promocionales', 'codigo')],
            'nombre' => ['required', 'string', 'min:3', 'max:120'],
            'tipo' => [
                'required',
                'string',
                Rule::in([
                    CampanaPromocional::TIPO_BIENVENIDA_CLUB,
                    CampanaPromocional::TIPO_REFERIDO_AMIGO,
                    CampanaPromocional::TIPO_REFERIDO_PREMIO,
                    CampanaPromocional::TIPO_DINAMICA_FACEBOOK,
                ]),
            ],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'producto_regalo_id' => ['required', 'integer', 'exists:pgsql.catalogo.productos,id'],
            'consumo_minimo_entre_semana_mxn' => ['nullable', 'numeric', 'min:0'],
            'consumo_minimo_fin_semana_mxn' => ['nullable', 'numeric', 'min:0'],
            'vigencia_dias_cupon' => ['nullable', 'integer', 'min:1', 'max:365'],
            'tope_canjes' => ['nullable', 'integer', 'min:1'],
            'tope_mensual_por_cliente' => ['nullable', 'integer', 'min:1'],
            'activo' => ['nullable', 'boolean'],
            'inicia_en' => ['nullable', 'date'],
            'termina_en' => ['nullable', 'date'],
        ]);

        $codigoBase = isset($validated['codigo']) && trim($validated['codigo']) !== ''
            ? Str::slug($validated['codigo'])
            : Str::slug($validated['nombre']).'-'.Str::lower(Str::random(4));

        $campana = CampanaPromocional::query()->create([
            'codigo' => mb_substr($codigoBase, 0, 60),
            'nombre' => trim($validated['nombre']),
            'tipo' => $validated['tipo'],
            'descripcion' => $validated['descripcion'] ?? null,
            'producto_regalo_id' => $validated['producto_regalo_id'],
            'consumo_minimo_entre_semana_mxn' => number_format((float) ($validated['consumo_minimo_entre_semana_mxn'] ?? 100), 2, '.', ''),
            'consumo_minimo_fin_semana_mxn' => number_format((float) ($validated['consumo_minimo_fin_semana_mxn'] ?? 135), 2, '.', ''),
            'vigencia_dias_cupon' => (int) ($validated['vigencia_dias_cupon'] ?? 10),
            'tope_canjes' => $validated['tope_canjes'] ?? null,
            'tope_mensual_por_cliente' => $validated['tope_mensual_por_cliente'] ?? null,
            'activo' => (bool) ($validated['activo'] ?? true),
            'inicia_en' => $validated['inicia_en'] ?? null,
            'termina_en' => $validated['termina_en'] ?? null,
        ]);

        $campana->load('productoRegalo:id,nombre,precio_base_mxn');

        return response()->json([
            'data' => [
                'id' => $campana->id,
                'codigo' => $campana->codigo,
                'nombre' => $campana->nombre,
                'tipo' => $campana->tipo,
                'descripcion' => $campana->descripcion,
                'producto_regalo_id' => $campana->producto_regalo_id,
                'producto_regalo_nombre' => $campana->productoRegalo->nombre,
                'producto_regalo_precio_mxn' => (string) $campana->productoRegalo->precio_base_mxn,
                'consumo_minimo_entre_semana_mxn' => (string) $campana->consumo_minimo_entre_semana_mxn,
                'consumo_minimo_fin_semana_mxn' => (string) $campana->consumo_minimo_fin_semana_mxn,
                'vigencia_dias_cupon' => $campana->vigencia_dias_cupon,
                'tope_canjes' => $campana->tope_canjes,
                'canjes_realizados' => $campana->canjes_realizados,
                'tope_mensual_por_cliente' => $campana->tope_mensual_por_cliente,
                'activo' => $campana->activo,
                'inicia_en' => $campana->inicia_en?->toIso8601String(),
                'termina_en' => $campana->termina_en?->toIso8601String(),
                'metricas' => ['emitidos' => 0, 'reservados' => 0, 'canjeados' => 0],
            ],
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function updateCampana(Request $request, CampanaPromocional $campana): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'nombre' => ['sometimes', 'string', 'min:3', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'producto_regalo_id' => ['sometimes', 'integer', 'exists:pgsql.catalogo.productos,id'],
            'consumo_minimo_entre_semana_mxn' => ['sometimes', 'numeric', 'min:0'],
            'consumo_minimo_fin_semana_mxn' => ['sometimes', 'numeric', 'min:0'],
            'vigencia_dias_cupon' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'tope_canjes' => ['nullable', 'integer', 'min:1'],
            'tope_mensual_por_cliente' => ['nullable', 'integer', 'min:1'],
            'activo' => ['sometimes', 'boolean'],
            'inicia_en' => ['nullable', 'date'],
            'termina_en' => ['nullable', 'date'],
        ]);

        if (array_key_exists('consumo_minimo_entre_semana_mxn', $validated)) {
            $validated['consumo_minimo_entre_semana_mxn'] = number_format((float) $validated['consumo_minimo_entre_semana_mxn'], 2, '.', '');
        }
        if (array_key_exists('consumo_minimo_fin_semana_mxn', $validated)) {
            $validated['consumo_minimo_fin_semana_mxn'] = number_format((float) $validated['consumo_minimo_fin_semana_mxn'], 2, '.', '');
        }

        $campana->update($validated);
        $campana->load('productoRegalo:id,nombre,precio_base_mxn');
        $campana->loadCount([
            'cupones as cupones_emitidos' => static fn ($q) => $q->where('estado', Cupon::ESTADO_EMITIDO),
            'cupones as cupones_reservados' => static fn ($q) => $q->where('estado', Cupon::ESTADO_RESERVADO),
            'cupones as cupones_canjeados' => static fn ($q) => $q->where('estado', Cupon::ESTADO_CANJEADO),
        ]);

        return response()->json([
            'data' => [
                'id' => $campana->id,
                'codigo' => $campana->codigo,
                'nombre' => $campana->nombre,
                'tipo' => $campana->tipo,
                'descripcion' => $campana->descripcion,
                'producto_regalo_id' => $campana->producto_regalo_id,
                'producto_regalo_nombre' => $campana->productoRegalo->nombre,
                'producto_regalo_precio_mxn' => (string) $campana->productoRegalo->precio_base_mxn,
                'consumo_minimo_entre_semana_mxn' => (string) $campana->consumo_minimo_entre_semana_mxn,
                'consumo_minimo_fin_semana_mxn' => (string) $campana->consumo_minimo_fin_semana_mxn,
                'vigencia_dias_cupon' => $campana->vigencia_dias_cupon,
                'tope_canjes' => $campana->tope_canjes,
                'canjes_realizados' => $campana->canjes_realizados,
                'tope_mensual_por_cliente' => $campana->tope_mensual_por_cliente,
                'activo' => $campana->activo,
                'inicia_en' => $campana->inicia_en?->toIso8601String(),
                'termina_en' => $campana->termina_en?->toIso8601String(),
                'metricas' => [
                    'emitidos' => (int) ($campana->cupones_emitidos ?? 0),
                    'reservados' => (int) ($campana->cupones_reservados ?? 0),
                    'canjeados' => (int) ($campana->cupones_canjeados ?? 0),
                ],
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function indexCupones(): JsonResponse
    {
        $cupones = Cupon::query()
            ->with([
                'campana:id,nombre,tipo',
                'productoRegalo:id,nombre,precio_base_mxn',
                'clienteClub:id,wa_id,nombre',
            ])
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(static fn (Cupon $cupon): array => [
                'id' => $cupon->id,
                'codigo' => $cupon->codigo,
                'estado' => $cupon->estado,
                'campana_id' => $cupon->campana_id,
                'campana_nombre' => $cupon->campana->nombre,
                'campana_tipo' => $cupon->campana->tipo,
                'producto_regalo_id' => $cupon->producto_regalo_id,
                'producto_regalo_nombre' => $cupon->productoRegalo->nombre,
                'cliente_wa_id' => $cupon->clienteClub?->wa_id,
                'cliente_nombre' => $cupon->clienteClub?->nombre,
                'orden_id' => $cupon->orden_id,
                'consumo_minimo_mxn' => $cupon->consumo_minimo_mxn !== null ? (string) $cupon->consumo_minimo_mxn : null,
                'descuento_aplicado_mxn' => $cupon->descuento_aplicado_mxn !== null ? (string) $cupon->descuento_aplicado_mxn : null,
                'expira_en' => $cupon->expira_en?->toIso8601String(),
                'reservado_en' => $cupon->reservado_en?->toIso8601String(),
                'canjeado_en' => $cupon->canjeado_en?->toIso8601String(),
                'created_at' => $cupon->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['data' => $cupones])->header('Cache-Control', 'no-store');
    }

    public function storeCupon(Request $request): JsonResponse
    {
        /** @var array{campana_id: int, dias_vigencia?: ?int} $validated */
        $validated = $request->validate([
            'campana_id' => ['required', 'integer', 'exists:pgsql.marketing.campanas_promocionales,id'],
            'dias_vigencia' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        /** @var CampanaPromocional $campana */
        $campana = CampanaPromocional::query()->findOrFail($validated['campana_id']);
        $cupon = $this->cuponService->emitirCuponManual(
            campana: $campana,
            diasVigencia: $validated['dias_vigencia'] ?? null,
        );

        return response()->json([
            'data' => [
                'id' => $cupon->id,
                'codigo' => $cupon->codigo,
                'estado' => $cupon->estado,
                'campana_id' => $cupon->campana_id,
                'campana_nombre' => $cupon->campana->nombre,
                'campana_tipo' => $cupon->campana->tipo,
                'producto_regalo_id' => $cupon->producto_regalo_id,
                'producto_regalo_nombre' => $cupon->productoRegalo->nombre,
                'consumo_minimo_mxn' => $cupon->consumo_minimo_mxn !== null ? (string) $cupon->consumo_minimo_mxn : null,
                'expira_en' => $cupon->expira_en?->toIso8601String(),
                'created_at' => $cupon->created_at?->toIso8601String(),
            ],
        ], 201)->header('Cache-Control', 'no-store');
    }
}
