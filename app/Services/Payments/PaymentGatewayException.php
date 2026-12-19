<?php
namespace App\Services\Payments;

/** Le prestataire de paiement est injoignable ou a refusé la demande. */
class PaymentGatewayException extends \RuntimeException {}
