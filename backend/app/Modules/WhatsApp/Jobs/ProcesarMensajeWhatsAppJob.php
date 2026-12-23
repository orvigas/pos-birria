<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Jobs;

use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use App\Modules\WhatsApp\Services\WhatsAppConversationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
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
        public readonly ?string $burstToken = null,
    ) {
        $this->onQueue('whatsapp');
    }

    public function handle(
        WhatsAppConversationService $service,
        WhatsAppSessionRepository $sessions,
    ): void {
        Context::add('correlation_id', $this->correlationId);

        $effectiveText = $this->text;

        if ($this->burstToken !== null) {
            $phoneHash = $sessions->phoneHash($this->from);
            $burstLockKey = "wa:burst_lock:{$phoneHash}";
            $burstKey = "wa:burst:{$phoneHash}";
            $burstTokenKey = "wa:burst_token:{$phoneHash}";

            $currentToken = Cache::get($burstTokenKey);
            if (! is_string($currentToken) || ! hash_equals($currentToken, $this->burstToken)) {
                return;
            }

            /** @var ?string $drainedText */
            $drainedText = Cache::lock($burstLockKey, 5)->block(3, function () use ($burstKey, $burstTokenKey): ?string {
                $latestToken = Cache::get($burstTokenKey);
                if (! is_string($latestToken) || ! hash_equals($latestToken, (string) $this->burstToken)) {
                    return null;
                }

                $raw = Cache::get($burstKey);
                Cache::forget($burstTokenKey);
                Cache::forget($burstKey);

                if (is_array($raw)) {
                    $parts = array_values(array_filter(
                        $raw,
                        static fn (mixed $v): bool => is_string($v) && trim($v) !== '',
                    ));
                    if ($parts !== []) {
                        return implode("\n", $parts);
                    }
                }

                return $this->text;
            });

            if ($drainedText === null) {
                return;
            }

            $effectiveText = $drainedText;
        }

        $service->handleIncomingMessage(
            $this->from,
            $this->wamid,
            $effectiveText,
            $this->interactiveId,
            $this->contactName,
            $this->location,
            $this->media,
        );
    }
}
