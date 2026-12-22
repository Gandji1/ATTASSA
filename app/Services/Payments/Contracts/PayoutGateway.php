<?php

namespace App\Services\Payments\Contracts;

use App\Models\WithdrawalRequest;

/** Envoi d'argent (retrait Mobile Money) par un prestataire. */
interface PayoutGateway
{
    public function key(): string;

    public function configured(): bool;

    /** Ce prestataire sait-il envoyer ce retrait ? (pays et opérateur du numéro, montant) */
    public function supports(WithdrawalRequest $w): bool;

    /**
     * Ordonne l'envoi. Ne doit jamais envoyer deux fois pour un même retrait (référence du retrait = clé d'idempotence).
     *
     * @return array{transaction_id: ?string, status: string} status : paid | failed | pending
     * @throws \App\Services\Payments\PayoutException
     */
    public function send(WithdrawalRequest $w): array;

    /** Statut réel d'un envoi, lu chez le prestataire. @return array{status: string, transaction_id: ?string} */
    public function check(WithdrawalRequest $w): array;
}
