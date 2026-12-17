<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Jobs;

use App\Modules\WhatsApp\Services\MetaCloudApiClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NotificarWhatsAppOrdenJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 20;

    public function __construct(
        public readonly string $waId,
        public readonly string $mensaje,
    ) {
        $this->onQueue('whatsapp');
    }

    public function handle(MetaCloudApiClient $client): void
    {
        if (! (bool) config('whatsapp.enabled', false)) {
            return;
        }

        $client->sendText($this->waId, $this->mensaje);
    }
}
