<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Pos\Services\TiempoEsperaService;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class ValidarPagoOrdenAction
{
    public function __construct(
        private RegistrarPagosOrdenAction $registrarPagos,
        private TiempoEsperaService $tiempoEspera,
        private ConfiguracionService $configuracion,
        private AuditContextResolver $contextResolver,
        private WhatsAppSessionRepository $sessionRepository,
    ) {}

    public function execute(
        Usuario $cajero,
        Orden $orden,
        ?string $claveRastreo = null,
        ?int $tiempoEstimadoMin = null,
    ): Orden {
        if (! $cajero->can('pos.ordenes.cobrar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para validar pagos.');
        }

        /** @var array{orden: Orden, wa_id: ?string, mensaje: ?string} $result */
        $result = DB::transaction(function () use ($cajero, $orden, $claveRastreo, $tiempoEstimadoMin): array {
            /** @var Orden $locked */
            $locked = Orden::query()
                ->whereKey($orden->id)
                ->lockForUpdate()
                ->with(['estado', 'canalVenta', 'turnoCaja', 'contactoWhatsapp', 'items'])
                ->firstOrFail();

            if ($locked->estado->codigo !== 'PENDIENTE_PAGO') {
                throw new DomainProblemException(
                    409,
                    'ORDEN_NO_PENDIENTE_PAGO',
                    'Solo se pueden validar pagos de órdenes en estado Pendiente de pago.',
                );
            }

            /** @var ?OrdenComprobantePago $comprobante */
            $comprobante = OrdenComprobantePago::query()
                ->where('orden_id', $locked->id)
                ->where('estado', 'pendiente')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($comprobante === null) {
                throw new DomainProblemException(
                    409,
                    'COMPROBANTE_NO_PENDIENTE',
                    'No existe un comprobante pendiente de validación para esta orden.',
                );
            }

            $comprobante->update([
                'estado' => 'aprobado',
                'validado_por_id' => $cajero->id,
                'validado_en' => now(),
            ]);

            $metodoTransferencia = MetodoPago::query()
                ->where('codigo', 'TRANSFERENCIA')
                ->where('activo', true)
                ->first();

            if ($metodoTransferencia === null) {
                throw new DomainProblemException(422, 'METODO_TRANSFERENCIA_INACTIVO', 'El método de pago TRANSFERENCIA no está disponible.');
            }

            $contacto = $locked->contactoWhatsapp;
            $refEsperada = $contacto !== null ? $contacto->referencia_pago_esperada : $locked->folio;
            $refFinal = $claveRastreo !== null && trim($claveRastreo) !== ''
                ? mb_substr(trim($claveRastreo), 0, 100)
                : "SPEI-{$refEsperada}/COMP-{$comprobante->id}";

            $cobrada = $this->registrarPagos->registrarDentroDeTransaccion($cajero, $locked, [[
                'metodo_pago_id' => $metodoTransferencia->id,
                'monto_mxn' => (string) $locked->total_mxn,
                'monto_recibido_mxn' => (string) $locked->total_mxn,
                'referencia' => $refFinal,
            ]]);

            $cobrada->update([
                'estado_operativo' => Orden::OPERATIVO_EN_COCINA,
                'expira_en' => null,
            ]);

            // registrarDentroDeTransaccion recarga los ítems; TiempoEsperaService necesita el SKU
            $locked->load('items.producto:id,sku');

            $rango = $tiempoEstimadoMin !== null
                ? $this->tiempoEspera->rangoDesdeMinutos($tiempoEstimadoMin)
                : $this->tiempoEspera->calcularParaOrden($locked);

            if ($contacto !== null) {
                $contacto->update(['tiempo_estimado_min' => $rango['min_minutos']]);
            }

            $ctx = $this->contextResolver->resolve();
            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $cajero->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $locked->turnoCaja->terminal_id,
                'modulo' => 'pos',
                'accion' => 'validar_pago_whatsapp',
                'paso' => 'pago_aprobado',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.ordenes',
                'entidad_id' => (string) $locked->id,
                'payload' => [
                    'folio' => $locked->folio,
                    'comprobante_id' => $comprobante->id,
                    'referencia' => $refFinal,
                    'tiempo_estimado_min' => $rango['min_minutos'],
                    'tiempo_estimado_max' => $rango['max_minutos'],
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
            ]);

            $cobrada->load(['contactoWhatsapp', 'comprobantesPago']);

            $waId = $contacto?->wa_id;
            $mensaje = null;
            if ($contacto !== null && $waId !== '') {
                $negocio = $this->configuracion->getString('negocio.nombre', 'Birriería El Muñeco');
                $direccion = $this->configuracion->getString('negocio.direccion', 'Cuautla, Morelos');
                $entregaTexto = match ($contacto->tipo_entrega) {
                    'DOMICILIO' => '🛵 Entrega: *Envío a domicilio*',
                    'COMER_AQUI' => "🍽️ Modalidad: *Comer aquí en sucursal* ({$direccion})",
                    default => "📍 Recoger en: *{$direccion}*",
                };

                $mensaje = "✅ *¡Pago confirmado!*\n\n"
                    ."Folio: *{$cobrada->folio}*\n"
                    ."Total pagado: *\${$cobrada->total_mxn} MXN*\n"
                    ."⏱️ Tiempo estimado: *{$rango['min_minutos']} a {$rango['max_minutos']} minutos*\n"
                    ."{$entregaTexto}\n\n"
                    ."Ya estamos preparando tu pedido en cocina. ¡Gracias por elegir *{$negocio}*!";
            }

            return ['orden' => $cobrada, 'wa_id' => $waId, 'mensaje' => $mensaje];
        });

        PosAlertVersion::bump($result['orden']->turno_caja_id);

        if ($result['wa_id'] !== null && $result['mensaje'] !== null) {
            NotificarWhatsAppOrdenJob::dispatch($result['wa_id'], $result['mensaje'])->onQueue('whatsapp');
        }

        if ($result['wa_id'] !== null && $result['wa_id'] !== '') {
            $this->sessionRepository->clearSiPerteneceAOrden($result['wa_id'], $result['orden']->id);
        }

        return $result['orden'];
    }
}
