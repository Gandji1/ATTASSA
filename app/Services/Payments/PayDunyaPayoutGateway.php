<?php

namespace App\Services\Payments;

use App\Models\PaymentProvider;
use App\Models\WithdrawalRequest;
use App\Services\Payments\Contracts\PayoutGateway;
use Illuminate\Http\Client\ConnectionException;

/**
 * Envoi d'argent par PayDunya (API de déboursement v2) : get-invoice (jeton) → submit-invoice (envoi) → check-status.
 * Le jeton est gardé dans payout_reference : un nouvel essai le reprend, il n'y a jamais deux envois pour un retrait.
 * Le déboursement n'existe qu'en production (pas de bac à sable). Le compte PayDunya doit être approvisionné.
 */
class PayDunyaPayoutGateway implements PayoutGateway
{
    private const BASE = 'https://app.paydunya.com/api/v2/disburse';

    /** [pays, opérateur Attasa] → withdraw_mode PayDunya */
    private const MODES = [
        'BJ:mtn_momo' => 'mtn-benin', 'BJ:moov_money' => 'moov-benin', 'BJ:celtiis_cash' => 'celtiis-cash',
        'CI:mtn_momo' => 'mtn-ci', 'CI:orange_money' => 'orange-money-ci', 'CI:moov_money' => 'moov-ci', 'CI:wave' => 'wave-ci',
        'SN:orange_money' => 'orange-money-senegal', 'SN:free_money' => 'free-money-senegal', 'SN:wave' => 'wave-senegal',
        'TG:mixx_yas' => 't-money-togo', 'TG:moov_money' => 'moov-togo',
        'ML:orange_money' => 'orange-money-mali',
        'BF:orange_money' => 'orange-money-burkina', 'BF:moov_money' => 'moov-burkina-faso',
        'CM:mtn_momo' => 'mtn-cameroun',
    ];

    public function key(): string { return PayDunyaGateway::KEY; }

    public function configured(): bool
    {
        return (new PayDunyaGateway)->configured();
    }

    public static function mode(WithdrawalRequest $w): ?string
    {
        $d = (array) $w->destination;
        if (($d['type'] ?? null) !== 'mobile_money') return null;
        $p = PhoneCountry::split($d['phone'] ?? null);

        return $p ? (self::MODES[$p['iso'].':'.($d['provider'] ?? '')] ?? null) : null;
    }

    public function supports(WithdrawalRequest $w): bool
    {
        // pas de bac à sable pour le déboursement ; montant entier en XOF
        return PaymentProvider::modeOf(PayDunyaGateway::KEY) === 'live' && self::mode($w) !== null && (float) $w->net_amount >= 1;
    }

    public function send(WithdrawalRequest $w): array
    {
        $d = (array) $w->destination;
        $p = PhoneCountry::split($d['phone'] ?? null) ?? throw new PayoutException('Numéro Mobile Money non pris en charge.');
        $mode = self::mode($w) ?? throw new PayoutException('Opérateur non pris en charge par PayDunya pour ce pays.');

        try {
            $token = $w->payout_reference;
            if ($token) {
                // Reprise : on regarde où en est le déboursement avant de le soumettre à nouveau
                $etat = $this->status($token);
                if ($etat !== 'created') return ['transaction_id' => $token, 'status' => $etat];
            } else {
                $r = PayDunyaGateway::http()->post(self::BASE.'/get-invoice', [
                    'account_alias' => $p['local'],
                    'amount'        => (int) round((float) $w->net_amount),
                    'withdraw_mode' => $mode,
                    'callback_url'  => route('webhooks.provider', ['provider' => PayDunyaGateway::KEY]),
                ]);
                $j = (array) $r->json();
                if ($r->serverError()) throw new PayoutException('PayDunya indisponible (HTTP '.$r->status().').', retryable: true);
                if (($j['response_code'] ?? '') !== '00' || empty($j['disburse_token'])) {
                    throw new PayoutException('Déboursement refusé par PayDunya : '.Json::error($j, $r->status()).' ('.($j['response_code'] ?? '?').')');
                }
                $token = (string) $j['disburse_token'];
                $w->update(['payout_reference' => $token]);
            }

            $s = PayDunyaGateway::http()->post(self::BASE.'/submit-invoice', ['disburse_invoice' => $token, 'disburse_id' => $w->reference]);
            $j = (array) $s->json();
            if ($s->serverError()) throw new PayoutException('PayDunya indisponible (HTTP '.$s->status().').', retryable: true);

            if (($j['response_code'] ?? '') === '00') {
                $st = strtolower((string) ($j['status'] ?? ''));
                if ($st === '' ) $st = str_contains(strtolower((string) ($j['response_text'] ?? '')), 'success') ? 'success' : 'pending';

                return ['transaction_id' => $token, 'status' => self::normalize($st)];
            }

            // Réponse d'erreur : on relit l'état réel avant de conclure (la consigne PayDunya)
            $etat = $this->status($token);
            if ($etat === 'created') {
                // pas parti : fonds insuffisants (4002), callback injoignable… → refus définitif, un autre prestataire peut prendre le relais
                throw new PayoutException('Déboursement refusé par PayDunya : '.Json::error($j, $s->status()).' ('.($j['response_code'] ?? '?').')');
            }

            return ['transaction_id' => $token, 'status' => $etat];
        } catch (ConnectionException $e) {
            throw new PayoutException('PayDunya injoignable : '.$e->getMessage(), retryable: true);
        }
    }

    public function check(WithdrawalRequest $w): array
    {
        if (! $w->payout_reference) throw new PayoutException('Aucun déboursement PayDunya enregistré pour ce retrait.', retryable: true);
        try {
            $s = $this->status((string) $w->payout_reference);
        } catch (ConnectionException $e) {
            throw new PayoutException('PayDunya injoignable : '.$e->getMessage(), retryable: true);
        }

        return ['status' => $s === 'created' ? 'pending' : $s, 'transaction_id' => (string) $w->payout_reference];
    }

    /** paid | failed | pending | created (jeton créé mais pas soumis) */
    private function status(string $token): string
    {
        $r = PayDunyaGateway::http()->post(self::BASE.'/check-status', ['disburse_invoice' => $token]);
        if ($r->serverError()) throw new PayoutException('PayDunya indisponible (HTTP '.$r->status().').', retryable: true);
        $j = (array) $r->json();
        if (($j['response_code'] ?? '') !== '00') {
            throw new PayoutException('Vérification PayDunya impossible : '.Json::error($j, $r->status()), retryable: true);
        }

        return strtolower((string) ($j['status'] ?? '')) === 'created' ? 'created' : self::normalize($j['status'] ?? 'pending');
    }

    /** PayDunya : success → versé ; failed → échec ; created/pending → en cours. */
    public static function normalize(?string $s): string
    {
        return match (strtolower(trim((string) $s))) {
            'success', 'completed' => 'paid',
            'failed', 'cancelled', 'canceled' => 'failed',
            default => 'pending',
        };
    }
}
