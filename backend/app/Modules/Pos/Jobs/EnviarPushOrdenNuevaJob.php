<?php

declare(strict_types=1);

namespace App\Modules\Pos\Jobs;

use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Services\WebPushSender;
use App\Modules\Seguridad\Models\PushSubscription;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EnviarPushOrdenNuevaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 20;

    public function __construct(
        public readonly int $ordenId,
        public readonly string $tipo = 'nueva_orden',
    ) {
        $this->onQueue('push');
    }

    public function handle(WebPushSender $sender): void
    {
        $orden = Orden::query()
            ->with(['canalVenta:id,codigo,nombre'])
            ->find($this->ordenId);

        if ($orden === null) {
            return;
        }

        $userIds = Usuario::query()
            ->activos()
            ->permission('pos.ordenes.crear')
            ->pluck('id');

        if ($userIds->isEmpty()) {
            return;
        }

        $subscriptions = PushSubscription::query()
            ->whereIn('usuario_id', $userIds)
            ->get();
        if ($subscriptions->isEmpty()) {
            return;
        }

        $canalNombre = $orden->canalVenta !== null ? $orden->canalVenta->nombre : 'WhatsApp';
        $cliente = $orden->referencia_cliente ?? 'Cliente';
        $titulo = $this->tipo === 'comprobante'
            ? "Comprobante por validar ({$canalNombre})"
            : "Nuevo pedido {$canalNombre}";

        $sender->sendToSubscriptions($subscriptions, [
            'title' => $titulo,
            'body' => "{$orden->folio} · {$cliente} · \${$orden->total_mxn} MXN",
            'url' => '/',
            'orden_id' => $orden->id,
            'folio' => $orden->folio,
            'tag' => "orden-wa-{$orden->id}-{$this->tipo}",
        ]);
    }
}
