<?php

namespace App\Services\Payments\Contracts;

use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Encaissement (recharge du portefeuille) par un prestataire. Le statut d'un paiement vient TOUJOURS de verify(), jamais d'une notification. */
interface TopupGateway
{
    public function key(): string;

    /** Les identifiants nécessaires sont-ils saisis ? */
    public function configured(): bool;

    /** Crée le paiement chez le prestataire et renvoie l'adresse de la page de paiement. */
    public function initialize(PaymentTransaction $tx, User $user, string $notifyUrl, string $returnUrl): string;

    /**
     * Interroge le prestataire (serveur à serveur) sur l'état réel du paiement.
     *
     * @return array{status: string, amount: ?float, currency: ?string, method: ?string, raw: array, provider_status?: ?string}
     *         status : succeeded | failed | pending
     */
    public function verify(PaymentTransaction $tx): array;

    /** Vérifie la connexion avec les identifiants saisis. @return array{ok: bool, message: string} */
    public function testConnection(): array;

    /**
     * Notification reçue du prestataire : vérifie sa signature (si le prestataire en fournit une) et renvoie le paiement
     * (PaymentTransaction) ou le retrait (WithdrawalRequest) à re-vérifier, ou null s'il n'y en a pas.
     * Le contenu de la notification n'est jamais cru : il sert seulement à savoir QUOI vérifier.
     *
     * @throws \App\Services\Payments\InvalidWebhookException signature fausse
     */
    public function handleWebhook(Request $request): ?Model;
}
