<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Jobs;

use App\Modules\WhatsApp\Services\WhatsAppConversationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;

class ProcesarMensajeWhatsAppJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    /**
     * @param  ?array{latitude: float, longitude: float, name?: string, address?: string}  $location
     * @param  ?array{id: string, mime_type?: string, filename?: string}  $media
     */
    public function __construct(
        public readonly string $from,
        public readonly string $wamid,
        public readonly string $text,
        public readonly ?string $interactiveId,
        public readonly string $contactName,
        public readonly string $correlationId,
        public readonly ?array $location = null,
        public readonly ?array $media = null,
    ) {
        $this->onQueue('whatsapp');
    }

    public function handle(WhatsAppConversationService $service): void
    {
        Context::add('correlation_id', $this->correlationId);

        $service->handleIncomingMessage(
            $this->from,
            $this->wamid,
            $this->text,
            $this->interactiveId,
            $this->contactName,
            $this->location,
            $this->media,
        );
    }
}
