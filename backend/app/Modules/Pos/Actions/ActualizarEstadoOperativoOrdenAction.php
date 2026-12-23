<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class ActualizarEstadoOperativoOrdenAction
{
    public function __construct(
        private ConfiguracionService $configuracion,
        private AuditContextResolver $contextResolver,
    ) {}

    public function execute(Usuario $usuario, Orden $orden, string $nuevoEstado): Orden
    {
        if (! $usuario->can('pos.ordenes.crear')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para actualizar el estado operativo de órdenes.');
        }

        /** @var array{orden: Orden, wa_id: ?string, mensaje: ?string} $result */
        $result = DB::transaction(function () use ($usuario, $orden, $nuevoEstado): array {
            /** @var Orden $locked */
            $locked = Orden::query()
                ->whereKey($orden->id)
                ->lockForUpdate()
                ->with(['estado', 'canalVenta', 'turnoCaja', 'contactoWhatsapp'])
                ->firstOrFail();

            if ($locked->estado?->codigo === 'CANCELADA' || $locked->estado_operativo === Orden::OPERATIVO_CANCELADA) {
                throw new DomainProblemException(409, 'TRANSICION_OPERATIVA_INVALIDA', 'No se puede cambiar el estado operativo de una orden cancelada.');
            }

            if ($locked->estado?->codigo === 'PENDIENTE_PAGO' || $locked->estado_operativo === Orden::OPERATIVO_PENDIENTE_VALIDACION) {
                throw new DomainProblemException(409, 'TRANSICION_OPERATIVA_INVALIDA', 'Valida primero el pago antes de avanzar el estado operativo de la orden.');
            }

            $contacto = $locked->contactoWhatsapp;
            $esDomicilio = $contacto?->tipo_entrega === 'DOMICILIO';

            if ($nuevoEstado === Orden::OPERATIVO_EN_REPARTO && ! $esDomicilio) {
                throw new DomainProblemException(422, 'EN_REPARTO_SOLO_DOMICILIO', 'El estado En reparto aplica únicamente a pedidos con entrega a domicilio.');
            }

            $estadoAnterior = $locked->estado_operativo;
            $permitidos = match ($estadoAnterior) {
                Orden::OPERATIVO_EN_COCINA => [Orden::OPERATIVO_LISTA],
                Orden::OPERATIVO_LISTA => $esDomicilio
                    ? [Orden::OPERATIVO_EN_REPARTO, Orden::OPERATIVO_ENTREGADA]
                    : [Orden::OPERATIVO_ENTREGADA],
                Orden::OPERATIVO_EN_REPARTO => [Orden::OPERATIVO_ENTREGADA],
                default => [],
            };

            if (! in_array($nuevoEstado, $permitidos, true)) {
                throw new DomainProblemException(
                    409,
                    'TRANSICION_OPERATIVA_INVALIDA',
                    "No se permite cambiar el estado operativo de '{$estadoAnterior}' a '{$nuevoEstado}'.",
                );
            }

            $locked->update(['estado_operativo' => $nuevoEstado]);

            $ctx = $this->contextResolver->resolve();
            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $usuario->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $locked->turnoCaja->terminal_id,
                'modulo' => 'pos',
                'accion' => 'actualizar_estado_operativo',
                'paso' => $nuevoEstado,
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.ordenes',
                'entidad_id' => (string) $locked->id,
                'payload' => [
                    'folio' => $locked->folio,
                    'estado_anterior' => $estadoAnterior,
                    'estado_nuevo' => $nuevoEstado,
                    'tipo_entrega' => $contacto?->tipo_entrega,
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
            ]);

            $locked->load([
                'estado',
                'canalVenta',
                'mesa',
                'usuario',
                'items.componentes',
                'items.modificadores',
                'pagos.metodoPago',
                'cancelacion.motivo',
                'contactoWhatsapp',
                'comprobantesPago',
            ]);

            $waId = $contacto?->wa_id;
            $mensaje = null;
            if ($contacto !== null && $waId !== null && $waId !== '') {
                $direccion = $this->configuracion->getString('negocio.direccion', 'Cuautla, Morelos');
                if ($nuevoEstado === Orden::OPERATIVO_LISTA) {
                    $mensaje = match ($contacto->tipo_entrega) {
                        'DOMICILIO' => "✅ *¡Tu pedido {$locked->folio} está listo!*\nEn breve nuestro repartidor saldrá hacia tu domicilio.",
                        'COMER_AQUI' => "🍽️ *¡Tu pedido {$locked->folio} está listo!*\nPuedes pasar a disfrutarlo en *{$direccion}*.",
                        default => "✅ *¡Tu pedido {$locked->folio} está listo para recoger!*\n📍 Te esperamos en *{$direccion}*.",
                    };
                } elseif ($nuevoEstado === Orden::OPERATIVO_EN_REPARTO) {
                    $mensaje = "🛵 *¡Tu pedido {$locked->folio} va en camino!*\nNuestro repartidor ya salió hacia tu domicilio. Por favor mantente atento.";
                }
            }

            return ['orden' => $locked, 'wa_id' => $waId, 'mensaje' => $mensaje];
        });

        PosAlertVersion::bump($result['orden']->turno_caja_id);

        if ($result['wa_id'] !== null && $result['mensaje'] !== null) {
            NotificarWhatsAppOrdenJob::dispatch($result['wa_id'], $result['mensaje'])->onQueue('whatsapp');
        }

        return $result['orden'];
    }
}
