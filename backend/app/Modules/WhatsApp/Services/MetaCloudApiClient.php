<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final readonly class MetaCloudApiClient
{
    /** @var list<int> */
    private const RETRYABLE_GRAPH_CODES = [1, 2, 4, 130429];

    public function normalizeOutboundPhone(string $waId): string
    {
        $digits = preg_replace('/\D+/', '', $waId) ?? '';

        if (strlen($digits) === 13 && str_starts_with($digits, '521')) {
            return '52'.substr($digits, 3);
        }

        return $digits;
    }

    public function sendText(string $to, string $body): bool
    {
        return $this->send([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizeOutboundPhone($to),
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => mb_substr($body, 0, 4096),
            ],
        ]);
    }

    public function sendLocationRequest(string $to, string $body): bool
    {
        return $this->send([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizeOutboundPhone($to),
            'type' => 'interactive',
            'interactive' => [
                'type' => 'location_request_message',
                'body' => [
                    'text' => mb_substr($body, 0, 1024),
                ],
                'action' => [
                    'name' => 'send_location',
                ],
            ],
        ]);
    }

    /**
     * @param  list<array{id: string, title: string}>  $buttons
     */
    public function sendButtons(
        string $to,
        string $body,
        array $buttons,
        ?string $header = null,
        ?string $footer = null,
    ): bool {
        $normalizedButtons = [];
        foreach (array_slice($buttons, 0, 3) as $btn) {
            $normalizedButtons[] = [
                'type' => 'reply',
                'reply' => [
                    'id' => mb_substr($btn['id'], 0, 256),
                    'title' => mb_substr($btn['title'], 0, 20),
                ],
            ];
        }

        $interactive = [
            'type' => 'button',
            'body' => ['text' => mb_substr($body, 0, 1024)],
            'action' => ['buttons' => $normalizedButtons],
        ];

        if ($header !== null && $header !== '') {
            $interactive['header'] = ['type' => 'text', 'text' => mb_substr($header, 0, 60)];
        }
        if ($footer !== null && $footer !== '') {
            $interactive['footer'] = ['text' => mb_substr($footer, 0, 60)];
        }

        return $this->send([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizeOutboundPhone($to),
            'type' => 'interactive',
            'interactive' => $interactive,
        ]);
    }

    /**
     * @param  list<array{title: string, rows: list<array{id: string, title: string, description?: string}>}>  $sections
     */
    public function sendList(
        string $to,
        string $body,
        string $buttonLabel,
        array $sections,
        ?string $header = null,
        ?string $footer = null,
    ): bool {
        $remainingRows = 10;
        $normalizedSections = [];

        foreach ($sections as $section) {
            if ($remainingRows <= 0) {
                break;
            }
            $rows = [];
            foreach ($section['rows'] as $row) {
                if ($remainingRows <= 0) {
                    break;
                }
                $item = [
                    'id' => mb_substr($row['id'], 0, 200),
                    'title' => mb_substr($row['title'], 0, 24),
                ];
                if (isset($row['description']) && $row['description'] !== '') {
                    $item['description'] = mb_substr($row['description'], 0, 72);
                }
                $rows[] = $item;
                $remainingRows--;
            }

            if ($rows !== []) {
                $normalizedSections[] = [
                    'title' => mb_substr($section['title'], 0, 24),
                    'rows' => $rows,
                ];
            }
        }

        if ($normalizedSections === []) {
            return $this->sendText($to, $body);
        }

        $interactive = [
            'type' => 'list',
            'body' => ['text' => mb_substr($body, 0, 1024)],
            'action' => [
                'button' => mb_substr($buttonLabel, 0, 20),
                'sections' => $normalizedSections,
            ],
        ];

        if ($header !== null && $header !== '') {
            $interactive['header'] = ['type' => 'text', 'text' => mb_substr($header, 0, 60)];
        }
        if ($footer !== null && $footer !== '') {
            $interactive['footer'] = ['text' => mb_substr($footer, 0, 60)];
        }

        return $this->send([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizeOutboundPhone($to),
            'type' => 'interactive',
            'interactive' => $interactive,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(array $payload): bool
    {
        $phoneNumberId = (string) config('whatsapp.phone_number_id', '');
        $accessToken = (string) config('whatsapp.access_token', '');
        $graphVersion = (string) config('whatsapp.graph_version', 'v21.0');

        if ($phoneNumberId === '' || $accessToken === '') {
            Log::warning('WhatsApp Cloud API credentials missing; skipping outbound message.');

            return false;
        }

        $url = "https://graph.facebook.com/{$graphVersion}/{$phoneNumberId}/messages";

        $firstResult = $this->attemptSend($url, $accessToken, $payload, true);
        if ($firstResult !== 'retry') {
            return $firstResult === 'ok';
        }

        usleep(250_000);

        return $this->attemptSend($url, $accessToken, $payload, false) === 'ok';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return 'ok'|'retry'|'fail'
     */
    private function attemptSend(string $url, string $accessToken, array $payload, bool $allowRetry): string
    {
        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->post($url, $payload);

            if ($response->successful()) {
                return 'ok';
            }

            if ($allowRetry && $this->shouldRetryResponse($response)) {
                return 'retry';
            }

            Log::warning('WhatsApp Cloud API returned non-2xx response.', [
                'status' => $response->status(),
                'error_code' => $response->json('error.code'),
                'error_subcode' => $response->json('error.error_subcode'),
            ]);

            return 'fail';
        } catch (ConnectionException $e) {
            $msg = strtolower($e->getMessage());
            $isTimeout = str_contains($msg, 'timed out') || str_contains($msg, 'timeout');

            if ($allowRetry && ! $isTimeout) {
                return 'retry';
            }

            Log::warning('WhatsApp Cloud API connection failure.', [
                'timeout' => $isTimeout,
                'retried' => ! $allowRetry,
            ]);

            return 'fail';
        }
    }

    private function shouldRetryResponse(Response $response): bool
    {
        $status = $response->status();
        if ($status === 429 || $status >= 500) {
            return true;
        }

        $graphCode = $response->json('error.code');

        return is_int($graphCode) && in_array($graphCode, self::RETRYABLE_GRAPH_CODES, true);
    }
}
