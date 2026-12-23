<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\WhatsApp\Jobs\ProcesarMensajeWhatsAppJob;
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final readonly class WhatsAppWebhookController
{
    private const MAX_PAYLOAD_BYTES = 3_145_728; // 3 MiB

    private const MAX_MESSAGE_AGE_SECONDS = 7200; // 2 horas

    private const BURST_TTL_SECONDS = 30;

    public function __construct(
        private ConfiguracionService $configuracion,
        private WhatsAppSessionRepository $sessions,
    ) {}

    public function verify(Request $request): Response
    {
        $mode = (string) ($request->query('hub_mode') ?? $request->query('hub.mode', ''));
        $token = (string) ($request->query('hub_verify_token') ?? $request->query('hub.verify_token', ''));
        $challenge = (string) ($request->query('hub_challenge') ?? $request->query('hub.challenge', ''));

        $expectedToken = (string) config('whatsapp.verify_token', '');

        if (
            $mode !== 'subscribe'
            || $expectedToken === ''
            || ! hash_equals($expectedToken, $token)
            || preg_match('/^[A-Za-z0-9_-]{1,128}$/', $challenge) !== 1
        ) {
            return response('Forbidden', 403)->header('Content-Type', 'text/plain');
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request): Response
    {
        if (! (bool) config('whatsapp.enabled', false)) {
            return response('', 200);
        }

        $rawBody = $request->getContent();
        if (strlen($rawBody) > self::MAX_PAYLOAD_BYTES) {
            return response('Payload Too Large', 413);
        }

        $signatureHeader = $request->header('X-Hub-Signature-256');
        if (! is_string($signatureHeader) || $signatureHeader === '') {
            return response('Unauthorized', 401);
        }

        $appSecret = (string) config('whatsapp.app_secret', '');
        if ($appSecret === '') {
            return response('Forbidden', 403);
        }

        $expectedSignature = 'sha256='.hash_hmac('sha256', $rawBody, $appSecret);
        if (! hash_equals($expectedSignature, $signatureHeader)) {
            return response('Forbidden', 403);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return response('', 200);
        }

        $expectedPhoneId = (string) config('whatsapp.phone_number_id', '');
        $seenTtl = (int) config('whatsapp.seen_ttl_seconds', 10800);
        $now = time();

        $entries = $payload['entry'] ?? [];
        if (! is_array($entries)) {
            return response('', 200);
        }

        foreach ($entries as $entry) {
            if (! is_array($entry) || ! isset($entry['changes']) || ! is_array($entry['changes'])) {
                continue;
            }

            foreach ($entry['changes'] as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? null;
                if (! is_array($value)) {
                    continue;
                }

                $metadataPhoneId = (string) ($value['metadata']['phone_number_id'] ?? '');
                if ($expectedPhoneId !== '' && $metadataPhoneId !== $expectedPhoneId) {
                    continue;
                }

                /** @var array<string, string> $contactsMap */
                $contactsMap = [];
                if (isset($value['contacts']) && is_array($value['contacts'])) {
                    foreach ($value['contacts'] as $c) {
                        if (is_array($c) && isset($c['wa_id']) && is_string($c['wa_id'])) {
                            $name = is_array($c['profile'] ?? null) && is_string($c['profile']['name'] ?? null)
                                ? $c['profile']['name']
                                : '';
                            $contactsMap[$c['wa_id']] = $name;
                        }
                    }
                }

                $messages = $value['messages'] ?? [];
                if (! is_array($messages)) {
                    continue;
                }

                foreach ($messages as $msg) {
                    if (! is_array($msg)) {
                        continue;
                    }

                    $wamid = is_string($msg['id'] ?? null) ? $msg['id'] : '';
                    $from = is_string($msg['from'] ?? null) ? $msg['from'] : '';
                    $timestamp = isset($msg['timestamp']) && is_numeric($msg['timestamp']) ? (int) $msg['timestamp'] : $now;

                    if ($wamid === '' || $from === '') {
                        continue;
                    }

                    if (abs($now - $timestamp) > self::MAX_MESSAGE_AGE_SECONDS) {
                        continue;
                    }

                    if (! Cache::add("wa:seen:{$wamid}", 1, $seenTtl)) {
                        continue;
                    }

                    [$text, $interactiveId, $location, $media] = $this->extractContent($msg);
                    if ($text === '' && $interactiveId === null && $location === null && $media === null) {
                        continue;
                    }

                    $contactName = $contactsMap[$from] ?? '';
                    $correlationId = (string) Str::uuid();

                    $this->dispatchMessageWithDebounce(
                        $from,
                        $wamid,
                        $text,
                        $interactiveId,
                        $contactName,
                        $correlationId,
                        $location,
                        $media,
                    );
                }
            }
        }

        return response('', 200);
    }

    /**
     * @param  ?array{latitude: float, longitude: float, name?: string, address?: string}  $location
     * @param  ?array{id: string, mime_type?: string, filename?: string}  $media
     */
    private function dispatchMessageWithDebounce(
        string $from,
        string $wamid,
        string $text,
        ?string $interactiveId,
        string $contactName,
        string $correlationId,
        ?array $location,
        ?array $media,
    ): void {
        $phoneHash = $this->sessions->phoneHash($from);
        $burstLockKey = "wa:burst_lock:{$phoneHash}";
        $burstKey = "wa:burst:{$phoneHash}";
        $burstTokenKey = "wa:burst_token:{$phoneHash}";

        $isPureText = $text !== '' && $interactiveId === null && $location === null && $media === null;
        $debounceSeconds = max(0, min(15, $this->configuracion->getInt('bot.debounce_segundos', 3)));

        if ($isPureText && $debounceSeconds > 0) {
            $burstToken = (string) Str::uuid();

            Cache::lock($burstLockKey, 5)->block(3, static function () use ($burstKey, $burstTokenKey, $text, $burstToken): void {
                $existing = Cache::get($burstKey);
                /** @var list<string> $messages */
                $messages = is_array($existing)
                    ? array_values(array_filter($existing, 'is_string'))
                    : [];
                $messages[] = $text;

                Cache::put($burstKey, $messages, self::BURST_TTL_SECONDS);
                Cache::put($burstTokenKey, $burstToken, self::BURST_TTL_SECONDS);
            });

            ProcesarMensajeWhatsAppJob::dispatch(
                $from,
                $wamid,
                $text,
                null,
                $contactName,
                $correlationId,
                null,
                null,
                $burstToken,
            )->delay(now()->addSeconds($debounceSeconds));

            return;
        }

        // Mensajes interactivos, ubicación, media o debounce=0: invalidar ráfaga pendiente y despachar inmediato
        Cache::lock($burstLockKey, 5)->block(3, static function () use ($burstKey, $burstTokenKey): void {
            Cache::forget($burstTokenKey);
            Cache::forget($burstKey);
        });

        ProcesarMensajeWhatsAppJob::dispatch(
            $from,
            $wamid,
            $text,
            $interactiveId,
            $contactName,
            $correlationId,
            $location,
            $media,
            null,
        );
    }

    /**
     * @param  array<string, mixed>  $msg
     * @return array{
     *     0: string,
     *     1: ?string,
     *     2: ?array{latitude: float, longitude: float, name?: string, address?: string},
     *     3: ?array{id: string, mime_type?: string, filename?: string}
     * }
     */
    private function extractContent(array $msg): array
    {
        $type = is_string($msg['type'] ?? null) ? $msg['type'] : '';

        if ($type === 'text' && is_array($msg['text'] ?? null)) {
            $body = is_string($msg['text']['body'] ?? null) ? trim($msg['text']['body']) : '';

            return [$body, null, null, null];
        }

        if ($type === 'image' && is_array($msg['image'] ?? null)) {
            $img = $msg['image'];
            $id = is_string($img['id'] ?? null) ? trim($img['id']) : '';
            if ($id !== '') {
                $media = ['id' => $id];
                if (is_string($img['mime_type'] ?? null)) {
                    $media['mime_type'] = $img['mime_type'];
                }
                $caption = is_string($img['caption'] ?? null) ? trim($img['caption']) : '';

                return [$caption, null, null, $media];
            }
        }

        if ($type === 'document' && is_array($msg['document'] ?? null)) {
            $doc = $msg['document'];
            $id = is_string($doc['id'] ?? null) ? trim($doc['id']) : '';
            if ($id !== '') {
                $media = ['id' => $id];
                if (is_string($doc['mime_type'] ?? null)) {
                    $media['mime_type'] = $doc['mime_type'];
                }
                if (is_string($doc['filename'] ?? null)) {
                    $media['filename'] = $doc['filename'];
                }
                $caption = is_string($doc['caption'] ?? null) ? trim($doc['caption']) : '';

                return [$caption, null, null, $media];
            }
        }

        if ($type === 'location' && is_array($msg['location'] ?? null)) {
            $loc = $msg['location'];
            if (isset($loc['latitude'], $loc['longitude']) && is_numeric($loc['latitude']) && is_numeric($loc['longitude'])) {
                $parsed = [
                    'latitude' => (float) $loc['latitude'],
                    'longitude' => (float) $loc['longitude'],
                ];
                if (is_string($loc['name'] ?? null) && trim($loc['name']) !== '') {
                    $parsed['name'] = trim($loc['name']);
                }
                if (is_string($loc['address'] ?? null) && trim($loc['address']) !== '') {
                    $parsed['address'] = trim($loc['address']);
                }

                return ['', null, $parsed, null];
            }
        }

        if ($type === 'interactive' && is_array($msg['interactive'] ?? null)) {
            $interactive = $msg['interactive'];
            $intType = is_string($interactive['type'] ?? null) ? $interactive['type'] : '';

            if ($intType === 'button_reply' && is_array($interactive['button_reply'] ?? null)) {
                $id = is_string($interactive['button_reply']['id'] ?? null) ? $interactive['button_reply']['id'] : null;
                $title = is_string($interactive['button_reply']['title'] ?? null) ? $interactive['button_reply']['title'] : '';

                return [$title, $id, null, null];
            }

            if ($intType === 'list_reply' && is_array($interactive['list_reply'] ?? null)) {
                $id = is_string($interactive['list_reply']['id'] ?? null) ? $interactive['list_reply']['id'] : null;
                $title = is_string($interactive['list_reply']['title'] ?? null) ? $interactive['list_reply']['title'] : '';

                return [$title, $id, null, null];
            }
        }

        return ['', null, null, null];
    }
}
