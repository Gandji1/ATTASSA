<?php

namespace App\Services\Push;

/** Envoi effectif d'un message Web Push (remplaçable dans les tests). */
interface PushTransport
{
    /**
     * @param  array<int, array{endpoint:string, p256dh:string, auth:string}>  $subscriptions
     * @return array<int, string>  adresses (endpoints) que le service push déclare expirées ou invalides
     */
    public function send(array $subscriptions, string $payload): array;
}
