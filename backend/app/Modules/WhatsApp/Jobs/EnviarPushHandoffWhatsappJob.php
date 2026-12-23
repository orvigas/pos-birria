<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Jobs;

use App\Modules\Pos\Services\WebPushSender;
use App\Modules\Seguridad\Models\PushSubscription;
use App\Modules\WhatsApp\Models\WhatsappConversacion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EnviarPushHandoffWhatsappJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 20;

    public function __construct(
        public readonly int $conversacionId,
        public readonly string $evento = 'nuevo_handoff',
    ) {
        $this->onQueue('push');
    }

    public function handle(WebPushSender $sender): void
    {
        /** @var ?WhatsappConversacion $conv */
        $conv = WhatsappConversacion::query()
            ->with('ultimoMensaje')
            ->find($this->conversacionId);

        if ($conv === null || $conv->estado === WhatsappConversacion::ESTADO_RESUELTA) {
            return;
        }

        $subscriptions = PushSubscription::query()->get();
        if ($subscriptions->isEmpty()) {
            return;
        }

        $cliente = $conv->nombre_perfil !== null && $conv->nombre_perfil !== ''
            ? $conv->nombre_perfil
            : $conv->wa_id;
        $esUrgente = $conv->prioridad >= WhatsappConversacion::PRIORIDAD_URGENTE;

        $titulo = match (true) {
            $esUrgente && $this->evento === 'nuevo_handoff' => 'Atención urgente WhatsApp',
            $this->evento === 'nuevo_handoff' => 'Cliente solicita atención humana',
            default => "Nuevo mensaje de {$cliente}",
        };

        $preview = $conv->ultimoMensaje !== null
            ? mb_substr($conv->ultimoMensaje->contenido, 0, 90)
            : $conv->motivo_handoff;

        $sender->sendToSubscriptions($subscriptions, [
            'title' => $titulo,
            'body' => "{$cliente}: {$preview}",
            'url' => '/',
            'conversacion_id' => $conv->id,
            'prioridad' => $conv->prioridad,
            'tag' => "wa-handoff-{$conv->id}-{$this->evento}",
        ]);
    }
}
