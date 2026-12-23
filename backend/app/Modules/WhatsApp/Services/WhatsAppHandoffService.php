<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\EnviarPushHandoffWhatsappJob;
use App\Modules\WhatsApp\Models\WhatsappConversacion;
use App\Modules\WhatsApp\Models\WhatsappMensaje;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class WhatsAppHandoffService
{
    public function __construct(
        private MetaCloudApiClient $client,
    ) {}

    public function findActiveByWaId(string $waId): ?WhatsappConversacion
    {
        $normalized = $this->client->normalizeOutboundPhone($waId);
        if ($normalized === '') {
            return null;
        }

        /** @var ?WhatsappConversacion $conv */
        $conv = WhatsappConversacion::query()
            ->where('wa_id', $normalized)
            ->whereIn('estado', [
                WhatsappConversacion::ESTADO_ABIERTA,
                WhatsappConversacion::ESTADO_EN_ATENCION,
            ])
            ->first();

        return $conv;
    }

    /**
     * @param  ?array<string, mixed>  $sessionContext
     * @return array{conversacion: WhatsappConversacion, created: bool}
     */
    public function openOrReuseHandoff(
        string $waId,
        string $contactName,
        string $motivo,
        ?string $initialMessage = null,
        ?string $wamid = null,
        string $tipo = WhatsappMensaje::TIPO_TEXT,
        ?array $sessionContext = null,
        ?int $turnoCajaId = null,
        ?int $ordenId = null,
        ?Usuario $actor = null,
    ): array {
        $normalizedWaId = $this->client->normalizeOutboundPhone($waId);
        $prioridad = in_array($motivo, [
            WhatsappConversacion::MOTIVO_QUEJA_RECLAMO,
            WhatsappConversacion::MOTIVO_PAGO_PROBLEMA,
        ], true)
            ? WhatsappConversacion::PRIORIDAD_URGENTE
            : WhatsappConversacion::PRIORIDAD_NORMAL;

        $resumen = $this->buildContextSummary($sessionContext);
        $nombrePerfil = trim($contactName) !== '' ? mb_substr(trim($contactName), 0, 120) : null;

        /** @var array{conversacion: WhatsappConversacion, created: bool} $result */
        $result = DB::transaction(function () use (
            $normalizedWaId,
            $nombrePerfil,
            $motivo,
            $prioridad,
            $resumen,
            $turnoCajaId,
            $ordenId,
            $initialMessage,
            $wamid,
            $tipo,
            $actor,
        ): array {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ["wa_handoff:{$normalizedWaId}"]);
            }

            /** @var ?WhatsappConversacion $existing */
            $existing = WhatsappConversacion::query()
                ->where('wa_id', $normalizedWaId)
                ->whereIn('estado', [
                    WhatsappConversacion::ESTADO_ABIERTA,
                    WhatsappConversacion::ESTADO_EN_ATENCION,
                ])
                ->lockForUpdate()
                ->first();

            $created = false;

            if ($existing === null) {
                try {
                    $existing = DB::transaction(static fn (): WhatsappConversacion => WhatsappConversacion::query()->create([
                        'wa_id' => $normalizedWaId,
                        'nombre_perfil' => $nombrePerfil,
                        'turno_caja_id' => $turnoCajaId,
                        'orden_id' => $ordenId,
                        'estado' => WhatsappConversacion::ESTADO_ABIERTA,
                        'motivo_handoff' => $motivo,
                        'prioridad' => $prioridad,
                        'resumen_contexto' => $resumen,
                        'ultimo_mensaje_entrante_en' => now(),
                        'derivado_en' => now(),
                    ]));
                    $created = true;
                } catch (UniqueConstraintViolationException) {
                    /** @var WhatsappConversacion $existing */
                    $existing = WhatsappConversacion::query()
                        ->where('wa_id', $normalizedWaId)
                        ->whereIn('estado', [
                            WhatsappConversacion::ESTADO_ABIERTA,
                            WhatsappConversacion::ESTADO_EN_ATENCION,
                        ])
                        ->firstOrFail();
                }
            } else {
                if ($prioridad > $existing->prioridad) {
                    $existing->prioridad = $prioridad;
                    $existing->motivo_handoff = $motivo;
                }
                if ($nombrePerfil !== null && ($existing->nombre_perfil === null || $existing->nombre_perfil === '')) {
                    $existing->nombre_perfil = $nombrePerfil;
                }
                if ($ordenId !== null && $existing->orden_id === null) {
                    $existing->orden_id = $ordenId;
                }
                $existing->ultimo_mensaje_entrante_en = now();
                $existing->save();
            }

            if ($initialMessage !== null && trim($initialMessage) !== '') {
                $this->insertMessageIfNotDuplicate(
                    $existing->id,
                    WhatsappMensaje::DIRECCION_ENTRANTE,
                    $tipo,
                    trim($initialMessage),
                    $wamid,
                    null,
                );
            }

            if ($created) {
                $this->logAudit(
                    'handoff_abierto',
                    $existing,
                    $actor,
                    [
                        'wa_id' => $existing->wa_id,
                        'motivo_handoff' => $existing->motivo_handoff,
                        'prioridad' => $existing->prioridad,
                        'turno_caja_id' => $existing->turno_caja_id,
                        'orden_id' => $existing->orden_id,
                    ],
                );
            }

            return ['conversacion' => $existing, 'created' => $created];
        });

        PosAlertVersion::bumpHandoff();
        EnviarPushHandoffWhatsappJob::dispatch(
            $result['conversacion']->id,
            $result['created'] ? 'nuevo_handoff' : 'mensaje_entrante',
        )->onQueue('push');

        return $result;
    }

    public function recordIncomingMessage(
        WhatsappConversacion $conversacion,
        string $contenido,
        ?string $wamid = null,
        string $tipo = WhatsappMensaje::TIPO_TEXT,
    ): WhatsappMensaje {
        /** @var WhatsappMensaje $mensaje */
        $mensaje = DB::transaction(function () use ($conversacion, $contenido, $wamid, $tipo): WhatsappMensaje {
            $msg = $this->insertMessageIfNotDuplicate(
                $conversacion->id,
                WhatsappMensaje::DIRECCION_ENTRANTE,
                $tipo,
                trim($contenido) !== '' ? trim($contenido) : '[Mensaje sin texto]',
                $wamid,
                null,
            );

            $conversacion->ultimo_mensaje_entrante_en = now();
            $conversacion->save();

            return $msg;
        });

        PosAlertVersion::bumpHandoff();
        EnviarPushHandoffWhatsappJob::dispatch($conversacion->id, 'mensaje_entrante')->onQueue('push');

        return $mensaje;
    }

    public function recordBotMessage(
        WhatsappConversacion $conversacion,
        string $contenido,
        string $tipo = WhatsappMensaje::TIPO_TEXT,
    ): WhatsappMensaje {
        return WhatsappMensaje::query()->create([
            'conversacion_id' => $conversacion->id,
            'direccion' => WhatsappMensaje::DIRECCION_SALIENTE_BOT,
            'tipo' => $tipo,
            'contenido' => $contenido,
        ]);
    }

    public function takeConversation(WhatsappConversacion $conversacion, Usuario $usuario): WhatsappConversacion
    {
        if ($conversacion->estado === WhatsappConversacion::ESTADO_RESUELTA) {
            throw new DomainProblemException(
                409,
                'CONVERSACION_RESUELTA',
                'La conversación ya fue resuelta y no puede tomarse.',
            );
        }

        /** @var WhatsappConversacion $updated */
        $updated = DB::transaction(function () use ($conversacion, $usuario): WhatsappConversacion {
            $anterior = [
                'estado' => $conversacion->estado,
                'asignado_a_id' => $conversacion->asignado_a_id,
            ];

            $conversacion->estado = WhatsappConversacion::ESTADO_EN_ATENCION;
            $conversacion->asignado_a_id = $usuario->id;
            if ($conversacion->atendido_en === null) {
                $conversacion->atendido_en = now();
            }
            $conversacion->save();

            WhatsappMensaje::query()->create([
                'conversacion_id' => $conversacion->id,
                'direccion' => WhatsappMensaje::DIRECCION_SALIENTE_HUMANO,
                'tipo' => WhatsappMensaje::TIPO_SYSTEM,
                'usuario_id' => $usuario->id,
                'contenido' => "{$usuario->nombre} tomó la conversación.",
            ]);

            $this->logAudit(
                'handoff_tomado',
                $conversacion,
                $usuario,
                ['asignado_a_id' => $usuario->id],
                $anterior,
                [
                    'estado' => $conversacion->estado,
                    'asignado_a_id' => $conversacion->asignado_a_id,
                ],
            );

            return $conversacion->refresh();
        });

        PosAlertVersion::bumpHandoff();

        return $updated->load(['asignadoA:id,nombre', 'orden:id,folio', 'ultimoMensaje']);
    }

    public function sendHumanReply(
        WhatsappConversacion $conversacion,
        Usuario $usuario,
        string $contenido,
    ): WhatsappMensaje {
        if ($conversacion->estado === WhatsappConversacion::ESTADO_RESUELTA) {
            throw new DomainProblemException(
                409,
                'CONVERSACION_RESUELTA',
                'La conversación ya fue resuelta. No es posible enviar mensajes.',
            );
        }

        if (! $conversacion->isWithin24hWindow()) {
            throw new DomainProblemException(
                409,
                'VENTANA_24H_EXPIRADA',
                'Han pasado más de 24 horas desde el último mensaje del cliente. Continúa la atención desde WhatsApp directo.',
                'Ventana de 24 horas expirada',
                [],
                [],
                ['wa_me_url' => $conversacion->waMeUrl()],
            );
        }

        $texto = trim($contenido);
        if ($texto === '') {
            throw new DomainProblemException(
                422,
                'CONTENIDO_VACIO',
                'El mensaje no puede estar vacío.',
            );
        }

        $sent = $this->client->sendText($conversacion->wa_id, $texto);
        if (! $sent) {
            throw new DomainProblemException(
                502,
                'WHATSAPP_ENVIO_FALLIDO',
                'No se pudo entregar el mensaje a WhatsApp Cloud API. Intenta nuevamente o usa el enlace directo.',
                'Error al enviar mensaje',
                [],
                [],
                ['wa_me_url' => $conversacion->waMeUrl()],
            );
        }

        /** @var WhatsappMensaje $mensaje */
        $mensaje = DB::transaction(function () use ($conversacion, $usuario, $texto): WhatsappMensaje {
            if ($conversacion->estado === WhatsappConversacion::ESTADO_ABIERTA) {
                $conversacion->estado = WhatsappConversacion::ESTADO_EN_ATENCION;
                $conversacion->asignado_a_id = $usuario->id;
                $conversacion->atendido_en = now();
                $conversacion->save();
            }

            $msg = WhatsappMensaje::query()->create([
                'conversacion_id' => $conversacion->id,
                'direccion' => WhatsappMensaje::DIRECCION_SALIENTE_HUMANO,
                'tipo' => WhatsappMensaje::TIPO_TEXT,
                'usuario_id' => $usuario->id,
                'contenido' => $texto,
            ]);

            $this->logAudit(
                'handoff_mensaje_enviado',
                $conversacion,
                $usuario,
                [
                    'mensaje_id' => $msg->id,
                    'longitud' => mb_strlen($texto),
                ],
            );

            return $msg;
        });

        PosAlertVersion::bumpHandoff();

        return $mensaje->load('usuario:id,nombre');
    }

    public function resolveConversation(
        WhatsappConversacion $conversacion,
        ?Usuario $usuario,
        bool $notificarCliente = true,
        string $razon = 'resuelta_por_agente',
    ): WhatsappConversacion {
        if ($conversacion->estado === WhatsappConversacion::ESTADO_RESUELTA) {
            return $conversacion->load(['asignadoA:id,nombre', 'orden:id,folio', 'ultimoMensaje']);
        }

        /** @var WhatsappConversacion $updated */
        $updated = DB::transaction(function () use ($conversacion, $usuario, $razon): WhatsappConversacion {
            $anterior = ['estado' => $conversacion->estado];

            $conversacion->estado = WhatsappConversacion::ESTADO_RESUELTA;
            $conversacion->resuelto_en = now();
            $conversacion->save();

            $actorLabel = $usuario !== null ? $usuario->nombre : 'Sistema';
            WhatsappMensaje::query()->create([
                'conversacion_id' => $conversacion->id,
                'direccion' => $usuario !== null
                    ? WhatsappMensaje::DIRECCION_SALIENTE_HUMANO
                    : WhatsappMensaje::DIRECCION_SALIENTE_BOT,
                'tipo' => WhatsappMensaje::TIPO_SYSTEM,
                'usuario_id' => $usuario?->id,
                'contenido' => "Conversación devuelta al bot por {$actorLabel} ({$razon}).",
            ]);

            $this->logAudit(
                'handoff_resuelto',
                $conversacion,
                $usuario,
                ['razon' => $razon],
                $anterior,
                ['estado' => $conversacion->estado],
                $razon,
            );

            return $conversacion->refresh();
        });

        if ($notificarCliente && $conversacion->isWithin24hWindow()) {
            $this->client->sendText(
                $conversacion->wa_id,
                '✅ Tu atención personalizada ha concluido y el asistente automático está activo de nuevo. Escribe *menú* cuando desees hacer un pedido.',
            );
        }

        PosAlertVersion::bumpHandoff();

        return $updated->load(['asignadoA:id,nombre', 'orden:id,folio', 'ultimoMensaje']);
    }

    private function insertMessageIfNotDuplicate(
        int $conversacionId,
        string $direccion,
        string $tipo,
        string $contenido,
        ?string $wamid,
        ?int $usuarioId,
    ): WhatsappMensaje {
        if ($wamid !== null && $wamid !== '') {
            /** @var ?WhatsappMensaje $dup */
            $dup = WhatsappMensaje::query()->where('wamid', $wamid)->first();
            if ($dup !== null) {
                return $dup;
            }
        }

        try {
            return DB::transaction(static fn (): WhatsappMensaje => WhatsappMensaje::query()->create([
                'conversacion_id' => $conversacionId,
                'direccion' => $direccion,
                'tipo' => $tipo,
                'wamid' => $wamid !== '' ? $wamid : null,
                'usuario_id' => $usuarioId,
                'contenido' => $contenido,
            ]));
        } catch (UniqueConstraintViolationException $e) {
            if ($wamid !== null && $wamid !== '') {
                /** @var ?WhatsappMensaje $dup */
                $dup = WhatsappMensaje::query()->where('wamid', $wamid)->first();
                if ($dup !== null) {
                    return $dup;
                }
            }

            throw $e;
        }
    }

    /**
     * @param  ?array<string, mixed>  $sessionContext
     */
    private function buildContextSummary(?array $sessionContext): ?string
    {
        if ($sessionContext === null) {
            return null;
        }

        $parts = [];
        $state = is_string($sessionContext['state'] ?? null) ? $sessionContext['state'] : null;
        if ($state !== null && $state !== '') {
            $parts[] = "Estado bot: {$state}";
        }

        $entrega = is_string($sessionContext['entrega'] ?? null) ? $sessionContext['entrega'] : null;
        if ($entrega !== null && $entrega !== '') {
            $parts[] = "Entrega: {$entrega}";
        }

        $cart = is_array($sessionContext['cart'] ?? null) ? $sessionContext['cart'] : [];
        if ($cart !== []) {
            $items = [];
            foreach ($cart as $item) {
                if (is_array($item) && isset($item['nombre'], $item['cantidad']) && is_string($item['nombre'])) {
                    $qty = is_numeric($item['cantidad']) ? (int) $item['cantidad'] : 1;
                    $items[] = "{$qty}x {$item['nombre']}";
                }
            }
            if ($items !== []) {
                $parts[] = 'Carrito: '.implode(', ', $items);
            }
        }

        $pendingOrdenId = is_int($sessionContext['pending_orden_id'] ?? null) ? $sessionContext['pending_orden_id'] : null;
        if ($pendingOrdenId !== null) {
            $parts[] = "Orden pendiente #{$pendingOrdenId}";
        }

        if ($parts === []) {
            return null;
        }

        return mb_substr(implode(' | ', $parts), 0, 1000);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  ?array<string, mixed>  $valoresAnteriores
     * @param  ?array<string, mixed>  $valoresNuevos
     */
    private function logAudit(
        string $accion,
        WhatsappConversacion $conversacion,
        ?Usuario $actor,
        array $payload = [],
        ?array $valoresAnteriores = null,
        ?array $valoresNuevos = null,
        ?string $motivo = null,
    ): void {
        $correlationId = Context::get('correlation_id');
        if (! is_string($correlationId) || $correlationId === '') {
            $correlationId = (string) Str::uuid();
        }

        AuditLog::query()->create([
            'correlation_id' => $correlationId,
            'usuario_id' => $actor?->id,
            'rol_snapshot' => $actor?->getRoleNames()->first(),
            'modulo' => 'whatsapp',
            'accion' => $accion,
            'paso' => 'completado',
            'estado' => EstadoAuditLog::Ok,
            'entidad' => 'pos.whatsapp_conversaciones',
            'entidad_id' => (string) $conversacion->id,
            'valores_anteriores' => $valoresAnteriores,
            'valores_nuevos' => $valoresNuevos,
            'payload' => $payload,
            'motivo' => $motivo,
        ]);
    }
}
