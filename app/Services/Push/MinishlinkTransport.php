<?php

namespace App\Services\Push;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class MinishlinkTransport implements PushTransport
{
    public function send(array $subscriptions, string $payload): array
    {
        // Un appel réveille le téléphone tout de suite et ne sert plus à rien une minute plus tard
        $appel = str_contains($payload, '"kind":"appel');
        $webPush = new WebPush(['VAPID' => [
            'subject'    => config('webpush.subject'),
            'publicKey'  => config('webpush.public_key'),
            'privateKey' => config('webpush.private_key'),
        ]], ['TTL' => $appel ? \App\Services\Calls\CallService::RING_SECONDS : (int) config('webpush.ttl'), 'urgency' => $appel ? 'high' : 'normal'], 20);

        foreach ($subscriptions as $s) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $s['endpoint'], 'publicKey' => $s['p256dh'], 'authToken' => $s['auth'], 'contentEncoding' => 'aes128gcm',
            ]), $payload);
        }
        $expired = [];
        foreach ($webPush->flush() as $report) {
            if (! $report->isSuccess() && $report->isSubscriptionExpired()) $expired[] = $report->getEndpoint();
        }
        return $expired;
    }
}
