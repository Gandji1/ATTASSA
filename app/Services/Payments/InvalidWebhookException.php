<?php

namespace App\Services\Payments;

/** Notification dont la signature ne correspond pas : ignorée, jamais traitée. */
class InvalidWebhookException extends \RuntimeException {}
