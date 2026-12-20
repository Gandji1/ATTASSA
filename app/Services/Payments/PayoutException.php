<?php

namespace App\Services\Payments;

/** Échec d'un envoi d'argent. $retryable : panne passagère (réseau, service indisponible) → on réessaiera ; sinon traitement manuel. */
class PayoutException extends \RuntimeException
{
    public function __construct(string $message, public bool $retryable = false)
    {
        parent::__construct($message);
    }
}
