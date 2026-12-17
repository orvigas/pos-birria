<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class RechazarPagoOrdenAction
{
    public function __construct(
        private AuditContextResolver $contextResolver,
    ) {}

    public function execute(
        Usuario $cajero,
        Orden $orden,
        string $motivoRechazo,
        bool $cancelarOrden = false,
    ): Orden {
        if (! $cajero->can('pos.ordenes.cobrar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para rechazar comprobantes.');
        }

        $motivo = trim($motivoRechazo);
        if ($motivo === '') {
            throw new DomainProblemException(422, 'MOTIVO_REQUERIDO', 'Debes indicar el motivo del rechazo.');
        }

        /** @var array{orden: Orden, wa_id: ?string, mensaje: ?string, ref_esperada: string} $result */
        $result = DB::transaction(function () use ($cajero, $orden, $motivo, $cancelarOrden): array {
            /** @var Orden $locked */
            $locked = Orden::query()
                ->whereKey($orden->id)
                ->lockForUpdate()
                ->with(['estado', 'canalVenta', 'turnoCaja', 'contactoWhatsapp'])
                ->firstOrFail();

            if ($locked->estado->codigo !== 'PENDIENTE_PAGO') {
                throw new DomainProblemException(
                    409,
                    'ORDEN_NO_PENDIENTE_PAGO',
                    'Solo se pueden rechazar comprobantes de órdenes en estado Pendiente de pago.',
                );
            }

            /** @var ?OrdenComprobantePago $comprobante */
            $comprobante = OrdenComprobantePago::query()
                ->where('orden_id', $locked->id)
                ->where('estado', 'pendiente')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($comprobante !== null) {
                $comprobante->update([
                    'estado' => 'rechazado',
                    'validado_por_id' => $cajero->id,
                    'validado_en' => now(),
                    'motivo_rechazo' => $motivo,
                ]);
            }

            $ctx = $this->contextResolver->resolve();

            if ($cancelarOrden) {
                $estadoCancelada = EstadoOrden::query()->where('codigo', 'CANCELADA')->firstOrFail();
                $locked->update(['estado_id' => $estadoCancelada->id]);

                OutboxEvent::query()->create([
                    'event_type' => 'pos.orden.cancelada',
                    'aggregate_id' => $locked->id,
                    'correlation_id' => $ctx['correlation_id'],
                    'payload' => [
                        'orden_id' => $locked->id,
                        'folio' => $locked->folio,
                        'motivo' => $motivo,
                        'reingresa_stock' => false,
                    ],
                ]);
            }

            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $cajero->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $locked->turnoCaja->terminal_id,
                'modulo' => 'pos',
                'accion' => 'rechazar_pago_whatsapp',
                'paso' => $cancelarOrden ? 'orden_cancelada' : 'comprobante_rechazado',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.ordenes',
                'entidad_id' => (string) $locked->id,
                'payload' => [
                    'folio' => $locked->folio,
                    'comprobante_id' => $comprobante?->id,
                    'motivo_rechazo' => $motivo,
                    'cancelar_orden' => $cancelarOrden,
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
                'motivo' => $motivo,
            ]);

            $locked->load(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'pagos.metodoPago', 'cancelacion.motivo', 'contactoWhatsapp', 'comprobantesPago']);

            $contacto = $locked->contactoWhatsapp;
            $waId = $contacto?->wa_id;
            $refEsperada = $contacto !== null ? $contacto->referencia_pago_esperada : $locked->folio;

            $mensaje = null;
            if ($waId !== null && $waId !== '') {
                $mensaje = $cancelarOrden
                    ? "❌ *Tu pedido {$locked->folio} fue cancelado.*\nMotivo: {$motivo}\n\nSi deseas hacer un nuevo pedido escribe *Hola*."
                    : "⚠️ *No pudimos validar tu comprobante* para el pedido *{$locked->folio}* (\${$locked->total_mxn} MXN).\nMotivo: *{$motivo}*\n\nPor favor envía aquí mismo una foto clara o PDF del comprobante correcto (Ref: *{$refEsperada}*).";
            }

            return [
                'orden' => $locked,
                'wa_id' => $waId,
                'mensaje' => $mensaje,
                'ref_esperada' => $refEsperada,
            ];
        });

        PosAlertVersion::bump($result['orden']->turno_caja_id);

        // Si se permite reenvío, aseguramos que la sesión de WhatsApp esté lista en esperando_comprobante
        if (! $cancelarOrden && $result['wa_id'] !== null && $result['wa_id'] !== '') {
            $phoneHash = hash_hmac('sha256', $result['wa_id'], (string) config('app.key'));
            $ttl = (int) config('whatsapp.session_ttl_seconds', 7200);
            $contactoOrden = $result['orden']->contactoWhatsapp;
            Cache::put(
                "wa:session:{$phoneHash}",
                (string) json_encode([
                    'state' => 'esperando_comprobante',
                    'cart' => [],
                    'selected_categoria_id' => null,
                    'pending_combo' => null,
                    'entrega' => $contactoOrden !== null ? $contactoOrden->tipo_entrega : 'RECOGER',
                    'nombre_cliente' => $contactoOrden?->nombre_perfil,
                    'direccion' => null,
                    'delivery_quote' => null,
                    'referencia_pago' => $result['ref_esperada'],
                    'pending_orden_id' => $result['orden']->id,
                    'draft_uuid' => (string) Str::uuid(),
                ], JSON_THROW_ON_ERROR),
                $ttl,
            );
        }

        if ($result['wa_id'] !== null && $result['mensaje'] !== null) {
            NotificarWhatsAppOrdenJob::dispatch($result['wa_id'], $result['mensaje'])->onQueue('whatsapp');
        }

        return $result['orden'];
    }
}
