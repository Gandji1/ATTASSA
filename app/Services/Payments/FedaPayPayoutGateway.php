<?php

namespace App\Services\Payments;

use App\Models\PaymentProvider;
use App\Models\WithdrawalRequest;
use App\Services\Payments\Contracts\PayoutGateway;
use Illuminate\Http\Client\ConnectionException;

/**
 * Envoi d'argent par FedaPay (« dépôts ») : POST /payouts (création, rien n'est encore envoyé) puis
 * PUT /payouts/start (envoi immédiat) puis GET /payouts/{id}. Le solde FedaPay doit être approvisionné.
 * L'identifiant du dépôt est gardé dans payout_reference : un nouvel essai reprend le même dépôt, jamais un second.
 */
class FedaPayPayoutGateway implements PayoutGateway
{
    /** [pays, opérateur Attasa] → mode FedaPay */
    private const MODES = [
        'BJ:mtn_momo' => 'mtn_open', 'BJ:moov_money' => 'moov', 'BJ:celtiis_cash' => 'sbin',
        'TG:mixx_yas' => 'togocel', 'TG:moov_money' => 'moov_tg',
        'CI:mtn_momo' => 'mtn_ci',
    ];

    public function key(): string { return FedaPayGateway::KEY; }

    public function configured(): bool
    {
        return filled(PaymentProvider::credential(FedaPayGateway::KEY, 'secret_key'));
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
        return self::mode($w) !== null && (float) $w->net_amount >= 1;
    }

    public function send(WithdrawalRequest $w): array
    {
        $d = (array) $w->destination;
        $p = PhoneCountry::split($d['phone'] ?? null) ?? throw new PayoutException('Numéro Mobile Money non pris en charge.');
        $mode = self::mode($w) ?? throw new PayoutException('Opérateur non pris en charge par FedaPay pour ce pays.');
        $base = FedaPayGateway::baseUrl();

        try {
            $id = $w->payout_reference;
            if ($id) {
                // Reprise : le dépôt existe déjà, on ne le recrée jamais
                $etat = $this->read($id);
                if ($etat['status'] !== 'created') return ['transaction_id' => $id, 'status' => $etat['status']];
            } else {
                $r = FedaPayGateway::http()->post($base.'/payouts', [
                    'amount'             => (int) round((float) $w->net_amount),
                    'currency'           => ['iso' => $w->currency],
                    'mode'               => $mode,
                    'merchant_reference' => $w->reference,
                    'custom_metadata'    => ['reference' => $w->reference],
                    'customer'           => [
                        'firstname'    => trim((string) ($w->user->first_name ?? '')) ?: 'Membre',
                        'lastname'     => trim((string) ($w->user->last_name ?? '')) ?: 'Attasa',
                        'phone_number' => ['number' => '+'.$p['dial'].$p['local'], 'country' => strtolower($p['iso'])],
                    ],
                ]);
                $this->guard($r, 'Création du dépôt refusée par FedaPay');
                $o = Json::object($r->json(), 'payout');
                $id = isset($o['id']) ? (string) $o['id'] : throw new PayoutException('FedaPay n\'a pas renvoyé d\'identifiant de dépôt.');
                $w->update(['payout_reference' => $id]);
            }

            $s = FedaPayGateway::http()->put($base.'/payouts/start', ['payouts' => [['id' => (int) $id]]]);
            $this->guard($s, 'Envoi refusé par FedaPay');
            $o = Json::list($s->json(), 'payout')[0] ?? [];

            return ['transaction_id' => $id, 'status' => self::normalize($o['status'] ?? 'started')];
        } catch (ConnectionException $e) {
            throw new PayoutException('FedaPay injoignable : '.$e->getMessage(), retryable: true);
        }
    }

    public function check(WithdrawalRequest $w): array
    {
        if (! $w->payout_reference) throw new PayoutException('Aucun dépôt FedaPay enregistré pour ce retrait.', retryable: true);
        try {
            $r = $this->read((string) $w->payout_reference);
        } catch (ConnectionException $e) {
            throw new PayoutException('FedaPay injoignable : '.$e->getMessage(), retryable: true);
        }

        return ['status' => $r['status'] === 'created' ? 'pending' : $r['status'], 'transaction_id' => (string) $w->payout_reference];
    }

    /** @return array{status: string} paid | failed | pending | created (créé, pas encore démarré) */
    private function read(string $id): array
    {
        $r = FedaPayGateway::http()->get(FedaPayGateway::baseUrl().'/payouts/'.$id);
        $this->guard($r, 'Lecture du dépôt impossible');
        $s = strtolower((string) (Json::object($r->json(), 'payout')['status'] ?? ''));

        return ['status' => $s === 'pending' ? 'created' : self::normalize($s)];
    }

    /** FedaPay : sent → versé ; failed → échec ; pending/started/processing → en cours. */
    public static function normalize(?string $s): string
    {
        return match (strtolower(trim((string) $s))) {
            'sent' => 'paid',
            'failed', 'canceled', 'cancelled' => 'failed',
            default => 'pending',
        };
    }

    private function guard(\Illuminate\Http\Client\Response $r, string $contexte): void
    {
        if ($r->successful()) return;
        $msg = $contexte.' : '.Json::error($r->json(), $r->status());
        throw new PayoutException($msg, retryable: $r->serverError() || $r->status() === 429);
    }
}
