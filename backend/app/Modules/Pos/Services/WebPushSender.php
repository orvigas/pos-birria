<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Modules\Seguridad\Models\PushSubscription;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushSender
{
    /**
     * @param  Collection<int, PushSubscription>  $subscriptions
     * @param  array<string, mixed>  $payload
     * @return array{sent: int, expired: int, failed: int}
     */
    public function sendToSubscriptions(Collection $subscriptions, array $payload): array
    {
        $publicKey = (string) config('webpush.public_key', '');
        $privateKey = (string) config('webpush.private_key', '');
        $subject = (string) config('webpush.subject', 'mailto:admin@birriaelmuneco.com');

        if ($publicKey === '' || $privateKey === '' || $subscriptions->isEmpty()) {
            return ['sent' => 0, 'expired' => 0, 'failed' => 0];
        }

        $webPush = new WebPush([
            'VAPID' => [
                'subject' => $subject,
                'publicKey' => $publicKey,
                'privateKey' => $privateKey,
            ],
        ]);
        $webPush->setReuseVAPIDHeaders(true);

        $jsonPayload = (string) json_encode($payload, JSON_THROW_ON_ERROR);
        /** @var array<string, int> $endpointToId */
        $endpointToId = [];

        foreach ($subscriptions as $sub) {
            $endpointToId[$sub->endpoint] = $sub->id;
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $sub->endpoint,
                    'publicKey' => $sub->p256dh,
                    'authToken' => $sub->auth,
                ]),
                $jsonPayload,
                ['TTL' => 300, 'urgency' => 'high'],
            );
        }

        $sent = 0;
        $expired = 0;
        $failed = 0;
        $expiredIds = [];

        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;

                continue;
            }

            $statusCode = $report->getResponse()?->getStatusCode();
            $endpoint = $report->getEndpoint();

            if ($report->isSubscriptionExpired() || in_array($statusCode, [404, 410], true)) {
                $expired++;
                if (isset($endpointToId[$endpoint])) {
                    $expiredIds[] = $endpointToId[$endpoint];
                }
            } else {
                $failed++;
                Log::warning('Web Push delivery failed.', [
                    'status' => $statusCode,
                    'reason' => $report->getReason(),
                ]);
            }
        }

        if ($expiredIds !== []) {
            PushSubscription::query()->whereIn('id', $expiredIds)->delete();
        }

        return ['sent' => $sent, 'expired' => $expired, 'failed' => $failed];
    }
}
