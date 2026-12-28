<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Jobs\EnviarPushRepartoListoJob;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenReparto;
use App\Modules\Pos\Models\RepartidorEstado;
use App\Modules\Pos\Services\AsignarRepartidorService;
use App\Modules\Pos\Services\CalcularEtaRepartoService;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class ActualizarEstadoOperativoOrdenAction
{
    public function __construct(
        private ConfiguracionService $configuracion,
        private AuditContextResolver $contextResolver,
        private AsignarRepartidorService $asignarRepartidor,
        private CalcularEtaRepartoService $calcularEta,
    ) {}

    public function execute(
        Usuario $usuario,
        Orden $orden,
        string $nuevoEstado,
        ?int $repartidorUsuarioId = null,
    ): Orden {
        $esOperadorCaja = $usuario->can('pos.ordenes.crear');
        $esRepartidor = $usuario->can('pos.reparto.actualizar');

        if (! $esOperadorCaja && ! $esRepartidor) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para actualizar el estado operativo de órdenes.');
        }

        /** @var array{orden: Orden, wa_id: ?string, mensaje: ?string, es_domicilio: bool, sugerido_repartidor_id: ?int} $result */
        $result = DB::transaction(function () use ($usuario, $orden, $nuevoEstado, $esOperadorCaja, $repartidorUsuarioId): array {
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

            if (! $esOperadorCaja) {
                $transicionRepartoPermitida = $esDomicilio && (
                    ($estadoAnterior === Orden::OPERATIVO_LISTA && $nuevoEstado === Orden::OPERATIVO_EN_REPARTO)
                    || ($estadoAnterior === Orden::OPERATIVO_EN_REPARTO && $nuevoEstado === Orden::OPERATIVO_ENTREGADA)
                );

                if (! $transicionRepartoPermitida) {
                    throw new DomainProblemException(
                        403,
                        'PERMISO_DENEGADO',
                        'Solo puedes tomar pedidos a domicilio listos para entrega o marcarlos como entregados.',
                    );
                }
            }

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

            $sugeridoIdParaPush = null;
            $etaInfo = null;
            $rutaToken = null;

            if ($nuevoEstado === Orden::OPERATIVO_LISTA && $esDomicilio) {
                $sugerido = $this->asignarRepartidor->sugerirEquitativo($locked->turno_caja_id);
                if ($sugerido !== null) {
                    $timeoutSeg = max(10, $this->configuracion->getInt('reparto.sugerencia_timeout_seg', 120));
                    OrdenReparto::query()->updateOrCreate(
                        ['orden_id' => $locked->id],
                        [
                            'sugerido_repartidor_id' => $sugerido->id,
                            'sugerido_expira_en' => now()->addSeconds($timeoutSeg),
                        ],
                    );
                    $sugeridoIdParaPush = $sugerido->id;
                }
            } elseif ($nuevoEstado === Orden::OPERATIVO_EN_REPARTO) {
                /** @var ?OrdenReparto $repartoExistente */
                $repartoExistente = OrdenReparto::query()
                    ->where('orden_id', $locked->id)
                    ->lockForUpdate()
                    ->first();

                if ($esOperadorCaja) {
                    if ($repartidorUsuarioId !== null) {
                        $candidato = Usuario::query()->activos()->find($repartidorUsuarioId);
                        if ($candidato === null || ! $candidato->can('pos.reparto.ver')) {
                            throw new DomainProblemException(422, 'REPARTIDOR_INVALIDO', 'El repartidor seleccionado no es válido o no está activo.');
                        }
                        $targetRepartidorId = $candidato->id;
                    } else {
                        $sugerido = null;
                        if ($repartoExistente?->sugerido_repartidor_id !== null) {
                            $sugeridoCand = Usuario::query()->activos()->find($repartoExistente->sugerido_repartidor_id);
                            $estadoCand = $sugeridoCand !== null ? RepartidorEstado::query()->find($sugeridoCand->id) : null;
                            if ($sugeridoCand !== null && ($estadoCand === null || $estadoCand->estado === RepartidorEstado::ESTADO_DISPONIBLE)) {
                                $sugerido = $sugeridoCand;
                            }
                        }

                        $sugerido ??= $this->asignarRepartidor->sugerirEquitativo($locked->turno_caja_id);

                        if ($sugerido === null) {
                            $hayRepartidoresConfigurados = Usuario::query()
                                ->activos()
                                ->permission('pos.reparto.ver')
                                ->exists();

                            if ($hayRepartidoresConfigurados) {
                                throw new DomainProblemException(
                                    422,
                                    'SIN_REPARTIDORES_DISPONIBLES',
                                    'No hay repartidores disponibles para asignar este pedido.',
                                );
                            }

                            $targetRepartidorId = $usuario->id;
                        } else {
                            $targetRepartidorId = $sugerido->id;
                        }
                    }
                } else {
                    $targetRepartidorId = $usuario->id;
                }

                if ($repartoExistente !== null && $repartoExistente->repartidor_usuario_id !== null && $repartoExistente->repartidor_usuario_id !== $targetRepartidorId) {
                    throw new DomainProblemException(
                        409,
                        'REPARTO_YA_ASIGNADO',
                        'Este pedido ya fue tomado por otro repartidor.',
                    );
                }

                $maxActivas = max(1, $this->configuracion->getInt('reparto.max_ordenes_activas', 1));
                $activasActuales = OrdenReparto::query()
                    ->where('repartidor_usuario_id', $targetRepartidorId)
                    ->where('orden_id', '!=', $locked->id)
                    ->whereNotNull('tomado_en')
                    ->whereNull('entregado_en')
                    ->count();

                if ($activasActuales >= $maxActivas) {
                    throw new DomainProblemException(
                        409,
                        'REPARTO_LIMITE_EN_RUTA',
                        'El repartidor ya tiene un pedido activo en ruta.',
                    );
                }

                $etaInfo = $this->calcularEta->calcular($locked, $targetRepartidorId);
                $rutaToken = ($repartoExistente !== null ? $repartoExistente->ruta_token : null) ?? (string) Str::uuid();
                $ahora = now();

                OrdenReparto::query()->updateOrCreate(
                    ['orden_id' => $locked->id],
                    [
                        'repartidor_usuario_id' => $targetRepartidorId,
                        'tomado_en' => ($repartoExistente !== null ? $repartoExistente->tomado_en : null) ?? $ahora,
                        'asignado_por_usuario_id' => $usuario->id,
                        'asignado_en' => $ahora,
                        'eta_min_minutos' => $etaInfo['eta_min'],
                        'eta_max_minutos' => $etaInfo['eta_max'],
                        'eta_estimada_en' => $etaInfo['eta_estimada_en'],
                        'distancia_km_snapshot' => $etaInfo['distancia_km'],
                        'ruta_token' => $rutaToken,
                    ],
                );

                $estadoRep = RepartidorEstado::query()->find($targetRepartidorId);
                if ($estadoRep === null) {
                    RepartidorEstado::query()->create([
                        'usuario_id' => $targetRepartidorId,
                        'estado' => RepartidorEstado::ESTADO_EN_RUTA,
                        'tracking_token' => (string) Str::uuid(),
                        'actualizado_en' => $ahora,
                    ]);
                } else {
                    $estadoRep->update([
                        'estado' => RepartidorEstado::ESTADO_EN_RUTA,
                        'actualizado_en' => $ahora,
                    ]);
                }
            } elseif ($nuevoEstado === Orden::OPERATIVO_ENTREGADA) {
                /** @var ?OrdenReparto $repartoExistente */
                $repartoExistente = OrdenReparto::query()
                    ->where('orden_id', $locked->id)
                    ->lockForUpdate()
                    ->first();

                $ahora = now();
                if ($repartoExistente !== null && $repartoExistente->entregado_en === null) {
                    $repartoExistente->update(['entregado_en' => $ahora]);
                }

                if ($repartoExistente?->repartidor_usuario_id !== null) {
                    $activasRestantes = OrdenReparto::query()
                        ->where('repartidor_usuario_id', $repartoExistente->repartidor_usuario_id)
                        ->whereNotNull('tomado_en')
                        ->whereNull('entregado_en')
                        ->count();

                    if ($activasRestantes === 0) {
                        RepartidorEstado::query()
                            ->where('usuario_id', $repartoExistente->repartidor_usuario_id)
                            ->update([
                                'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
                                'disponible_desde' => $ahora,
                                'ultima_entrega_en' => $ahora,
                                'actualizado_en' => $ahora,
                            ]);
                    }
                }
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
                'reparto.repartidor',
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
                    $horaEstimada = $etaInfo['eta_estimada_en']
                        ->copy()
                        ->setTimezone('America/Mexico_City')
                        ->format('H:i');
                    $baseUrl = rtrim((string) config('delivery.tracking_base_url', 'https://birriaelmuneco.com'), '/');
                    $linkRastreo = "{$baseUrl}/rastreo/{$rutaToken}";
                    $mensaje = "🛵 *¡Tu pedido {$locked->folio} va en camino!*\n"
                        ."Llegará en aprox. *{$etaInfo['eta_min']} a {$etaInfo['eta_max']} min* (alrededor de las *{$horaEstimada}*).\n"
                        ."📍 Sigue tu pedido en vivo: {$linkRastreo}";
                } elseif ($esDomicilio) {
                    $negocio = $this->configuracion->getString('negocio.nombre', 'Birriería El Muñeco');
                    $mensaje = "✅ ¡Tu pedido *{$locked->folio}* fue entregado con éxito! Gracias por tu compra en *{$negocio}*. ¡Que lo disfrutes!";
                }
            }

            return [
                'orden' => $locked,
                'wa_id' => $waId,
                'mensaje' => $mensaje,
                'es_domicilio' => $esDomicilio,
                'sugerido_repartidor_id' => $sugeridoIdParaPush,
            ];
        });

        PosAlertVersion::bump($result['orden']->turno_caja_id);

        if ($nuevoEstado === Orden::OPERATIVO_LISTA && $result['es_domicilio']) {
            EnviarPushRepartoListoJob::dispatch($result['orden']->id, $result['sugerido_repartidor_id'])->onQueue('push');
        }

        if ($result['wa_id'] !== null && $result['mensaje'] !== null) {
            NotificarWhatsAppOrdenJob::dispatch($result['wa_id'], $result['mensaje'])->onQueue('whatsapp');
        }

        return $result['orden'];
    }
}
