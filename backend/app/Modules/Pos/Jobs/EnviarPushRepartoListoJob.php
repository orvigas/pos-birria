<?php

declare(strict_types=1);

namespace App\Modules\Pos\Jobs;

use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Services\WebPushSender;
use App\Modules\Seguridad\Models\PushSubscription;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EnviarPushRepartoListoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 20;

    public function __construct(
        public readonly int $ordenId,
        public readonly ?int $repartidorObjetivoId = null,
    ) {
        $this->onQueue('push');
    }

    public function handle(WebPushSender $sender): void
    {
        $orden = Orden::query()
            ->with(['contactoWhatsapp'])
            ->find($this->ordenId);

        if ($orden === null) {
            return;
        }

        if ($this->repartidorObjetivoId !== null) {
            $userIds = Usuario::query()
                ->activos()
                ->whereKey($this->repartidorObjetivoId)
                ->permission('pos.reparto.ver')
                ->pluck('id');
        } else {
            $userIds = Usuario::query()
                ->activos()
                ->permission('pos.reparto.ver')
                ->pluck('id');
        }

        if ($userIds->isEmpty()) {
            return;
        }

        $subscriptions = PushSubscription::query()
            ->whereIn('usuario_id', $userIds)
            ->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        $contacto = $orden->contactoWhatsapp;
        $cliente = ($orden->referencia_cliente !== null && $orden->referencia_cliente !== '')
            ? $orden->referencia_cliente
            : ($contacto !== null ? ($contacto->nombre_perfil ?? 'Cliente') : 'Cliente');
        $direccion = $contacto?->direccion_entrega;
        $body = $direccion !== null && $direccion !== ''
            ? "{$orden->folio} · {$cliente} · {$direccion}"
            : "{$orden->folio} · {$cliente}";

        $sender->sendToSubscriptions($subscriptions, [
            'title' => 'Pedido listo para entrega',
            'body' => $body,
            'url' => '/?tab=reparto',
            'orden_id' => $orden->id,
            'folio' => $orden->folio,
            'tag' => "orden-reparto-lista-{$orden->id}",
        ]);
    }
}
