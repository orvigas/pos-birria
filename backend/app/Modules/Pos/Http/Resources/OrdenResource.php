<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Resources;

use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OrdenItemComponente;
use App\Modules\Pos\Models\OrdenItemModificador;
use App\Modules\Pos\Models\OrdenPago;
use App\Modules\Pos\Services\TiempoEsperaService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Orden */
class OrdenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $estadoCodigo = $this->relationLoaded('estado') ? $this->estado?->codigo : null;

        $links = [
            'self' => route('api.v1.pos.ordenes.show', ['orden' => $this->id]),
        ];

        if (in_array($estadoCodigo, ['ABIERTA', 'EN_COCINA'], true)) {
            $links['pagos'] = route('api.v1.pos.ordenes.pagos.store', ['orden' => $this->id]);
            $links['cancelacion'] = route('api.v1.pos.ordenes.cancelacion', ['orden' => $this->id]);
        } elseif ($estadoCodigo === 'PENDIENTE_PAGO') {
            $links['comprobante'] = route('api.v1.pos.ordenes.comprobante.show', ['orden' => $this->id]);
            $links['validar_pago'] = route('api.v1.pos.ordenes.validar-pago', ['orden' => $this->id]);
            $links['rechazar_pago'] = route('api.v1.pos.ordenes.rechazar-pago', ['orden' => $this->id]);
            $links['cancelacion'] = route('api.v1.pos.ordenes.cancelacion', ['orden' => $this->id]);
        } elseif ($estadoCodigo === 'COBRADA') {
            $links['cancelacion'] = route('api.v1.pos.ordenes.cancelacion', ['orden' => $this->id]);
            if (in_array($this->estado_operativo, [Orden::OPERATIVO_EN_COCINA, Orden::OPERATIVO_LISTA, Orden::OPERATIVO_EN_REPARTO], true)) {
                $links['estado_operativo'] = route('api.v1.pos.ordenes.estado-operativo', ['orden' => $this->id]);
            }
        }

        $ultimoComprobante = null;
        $hashDuplicado = false;
        if ($this->relationLoaded('comprobantesPago') && $this->comprobantesPago->isNotEmpty()) {
            /** @var ?OrdenComprobantePago $ultimo */
            $ultimo = $this->comprobantesPago->sortByDesc('id')->first();
            if ($ultimo !== null) {
                $hashDuplicado = OrdenComprobantePago::query()
                    ->where('hash_sha256', $ultimo->hash_sha256)
                    ->where('orden_id', '!=', $this->id)
                    ->exists();

                $ultimoComprobante = [
                    'id' => $ultimo->id,
                    'mime_type' => $ultimo->mime_type,
                    'tamano_bytes' => $ultimo->tamano_bytes,
                    'estado' => $ultimo->estado,
                    'motivo_rechazo' => $ultimo->motivo_rechazo,
                    'hash_duplicado' => $hashDuplicado,
                    'creado_en' => $ultimo->creado_en->toIso8601String(),
                    'url' => route('api.v1.pos.ordenes.comprobante.show', ['orden' => $this->id]),
                ];
            }
        }

        $tiempoSugerido = null;
        if ($estadoCodigo === 'PENDIENTE_PAGO' && $this->relationLoaded('items')) {
            /** @var TiempoEsperaService $tiempoSvc */
            $tiempoSvc = app(TiempoEsperaService::class);
            $tiempoSugerido = $tiempoSvc->calcularParaOrden($this->resource);
        }

        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'folio' => $this->folio,
            'turno_caja_id' => $this->turno_caja_id,
            'referencia_cliente' => $this->referencia_cliente,
            'subtotal_mxn' => (string) $this->subtotal_mxn,
            'impuestos_mxn' => (string) $this->impuestos_mxn,
            'descuento_mxn' => (string) $this->descuento_mxn,
            'total_mxn' => (string) $this->total_mxn,
            'notas' => $this->notas,
            'estado_operativo' => $this->estado_operativo ?: Orden::OPERATIVO_EN_COCINA,
            'expira_en' => $this->expira_en?->toIso8601String(),
            'creado_en' => $this->creado_en->toIso8601String(),
            'cobrado_en' => $this->cobrado_en?->toIso8601String(),
            'estado' => $this->whenLoaded('estado', fn (): ?array => $this->estado !== null ? [
                'id' => $this->estado->id,
                'codigo' => $this->estado->codigo,
                'nombre' => $this->estado->nombre,
            ] : null),
            'canal_venta' => $this->whenLoaded('canalVenta', fn (): ?array => $this->canalVenta !== null ? [
                'id' => $this->canalVenta->id,
                'codigo' => $this->canalVenta->codigo,
                'nombre' => $this->canalVenta->nombre,
            ] : null),
            'mesa' => $this->whenLoaded('mesa', fn (): ?array => $this->mesa !== null ? [
                'id' => $this->mesa->id,
                'codigo' => $this->mesa->codigo,
                'nombre' => $this->mesa->nombre,
            ] : null),
            'usuario' => $this->whenLoaded('usuario', fn (): ?array => $this->usuario !== null ? [
                'id' => $this->usuario->id,
                'nombre' => $this->usuario->nombre,
            ] : null),
            'items' => $this->whenLoaded('items', fn (): array => $this->items->map(static fn (OrdenItem $item): array => [
                'id' => $item->id,
                'producto_id' => $item->producto_id,
                'menu_id' => $item->menu_id,
                'nombre_snapshot' => $item->nombre_snapshot,
                'cantidad' => $item->cantidad,
                'precio_unitario_mxn' => (string) $item->precio_unitario_mxn,
                'subtotal_mxn' => (string) $item->subtotal_mxn,
                'tasa_iva_snapshot' => (string) $item->tasa_iva_snapshot,
                'estado' => $item->estado->value,
                'notas' => $item->notas,
                'componentes' => $item->relationLoaded('componentes')
                    ? $item->componentes->map(static fn (OrdenItemComponente $c): array => [
                        'componente_producto_id' => $c->componente_producto_id,
                        'nombre_snapshot' => $c->nombre_snapshot,
                        'cantidad' => $c->cantidad,
                        'precio_extra_total_mxn' => (string) $c->precio_extra_total_mxn,
                    ])->values()->all()
                    : [],
                'modificadores' => $item->relationLoaded('modificadores')
                    ? $item->modificadores->map(static fn (OrdenItemModificador $m): array => [
                        'modificador_id' => $m->modificador_id,
                        'nombre_snapshot' => $m->nombre_snapshot,
                        'precio_extra_mxn' => (string) $m->precio_extra_mxn,
                    ])->values()->all()
                    : [],
            ])->values()->all()),
            'pagos' => $this->whenLoaded('pagos', fn (): array => $this->pagos->map(static fn (OrdenPago $p): array => [
                'id' => $p->id,
                'metodo_pago_id' => $p->metodo_pago_id,
                'metodo_pago' => $p->relationLoaded('metodoPago') ? $p->metodoPago?->nombre : null,
                'monto_mxn' => (string) $p->monto_mxn,
                'monto_recibido_mxn' => (string) $p->monto_recibido_mxn,
                'cambio_mxn' => (string) $p->cambio_mxn,
                'propina_mxn' => (string) $p->propina_mxn,
                'referencia' => $p->referencia,
                'pagado_en' => $p->pagado_en->toIso8601String(),
            ])->values()->all()),
            'cancelacion' => $this->whenLoaded('cancelacion', fn (): ?array => $this->cancelacion !== null ? [
                'motivo_id' => $this->cancelacion->motivo_id,
                'motivo' => $this->cancelacion->relationLoaded('motivo') ? $this->cancelacion->motivo?->nombre : null,
                'reingresa_stock' => $this->cancelacion->reingresa_stock,
                'detalle' => $this->cancelacion->detalle,
                'autorizado_por_id' => $this->cancelacion->autorizado_por_id,
                'cancelado_en' => $this->cancelacion->cancelado_en->toIso8601String(),
            ] : null),
            'contacto_whatsapp' => $this->whenLoaded('contactoWhatsapp', fn (): ?array => $this->contactoWhatsapp !== null ? [
                'tipo_entrega' => $this->contactoWhatsapp->tipo_entrega,
                'referencia_pago_esperada' => $this->contactoWhatsapp->referencia_pago_esperada,
                'tiempo_estimado_min' => $this->contactoWhatsapp->tiempo_estimado_min,
                'direccion_entrega' => $this->contactoWhatsapp->direccion_entrega,
                'referencias_domicilio' => $this->contactoWhatsapp->referencias_domicilio,
                'maps_url' => $this->contactoWhatsapp->maps_url,
                'distancia_km' => $this->contactoWhatsapp->distancia_km !== null ? (string) $this->contactoWhatsapp->distancia_km : null,
                'latitud' => $this->contactoWhatsapp->latitud !== null ? (float) $this->contactoWhatsapp->latitud : null,
                'longitud' => $this->contactoWhatsapp->longitud !== null ? (float) $this->contactoWhatsapp->longitud : null,
            ] : null),
            'reparto' => $this->whenLoaded('reparto', fn (): ?array => $this->reparto !== null ? [
                'repartidor_id' => $this->reparto->repartidor_usuario_id,
                'repartidor_nombre' => $this->reparto->relationLoaded('repartidor') ? $this->reparto->repartidor?->nombre : null,
                'sugerido_repartidor_id' => $this->reparto->sugerido_repartidor_id,
                'sugerido_expira_en' => $this->reparto->sugerido_expira_en?->toIso8601String(),
                'tomado_en' => $this->reparto->tomado_en?->toIso8601String(),
                'entregado_en' => $this->reparto->entregado_en?->toIso8601String(),
                'eta_min_minutos' => $this->reparto->eta_min_minutos,
                'eta_max_minutos' => $this->reparto->eta_max_minutos,
                'eta_estimada_en' => $this->reparto->eta_estimada_en?->setTimezone('America/Mexico_City')->toIso8601String(),
                'ruta_token' => $this->reparto->ruta_token,
            ] : null),
            'comprobante_pago' => $ultimoComprobante,
            'tiempo_espera_sugerido' => $tiempoSugerido,
            'links' => $links,
        ];
    }
}
