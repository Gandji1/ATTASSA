<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registre comptable de la plateforme : une ligne par paiement d'un membre que la plateforme a encaissé
 * ou intermédié (voir Wallet::transfer). Chaque ligne dit ce que le membre a payé (`gross`), ce qui a été
 * reversé à un bénéficiaire (`payee_amount`) et ce que la plateforme garde (`commission`).
 * `gross = payee_amount + commission` : aucun franc ne se perd entre les deux.
 */
class PlatformRevenue extends Model
{
    protected $fillable = ['source', 'reference', 'payer_id', 'payee_id', 'gross', 'payee_amount', 'commission', 'currency'];
    protected $casts = ['gross' => 'decimal:2', 'payee_amount' => 'decimal:2', 'commission' => 'decimal:2'];

    /** Libellés lisibles pour l'administration. */
    public const SOURCES = [
        'cadeau_live'      => 'Cadeaux de live',
        'pourboire'        => 'Pourboires',
        'etoiles'          => 'Étoiles',
        'abonnement_page'  => 'Abonnements de pages',
        'billet_evenement' => 'Billets d\'événements',
        'vente_marketplace' => 'Ventes sécurisées Marketplace',
        'transfert'        => 'Transferts',
        'autocollants'     => 'Packs de stickers',
        'boost_publication' => 'Boosts de publications',
        'publicite'        => 'Campagnes publicitaires',
        'frais_retrait'    => 'Frais de retrait',
        'credit_offert'    => 'Crédits offerts (dépense)',
        'gains_createurs'  => 'Gains versés aux créateurs (dépense)',
        'dotation'         => 'Dotations de bienvenue (dépense)',
    ];

    /** Ce que la plateforme garde pour elle, par opposition aux sommes reversées aux membres. */
    public const DEPENSES = ['credit_offert', 'gains_createurs', 'dotation'];

    public function payer() { return $this->belongsTo(User::class, 'payer_id'); }
    public function payee() { return $this->belongsTo(User::class, 'payee_id'); }

    public function getLibelleAttribute(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }

    /**
     * Inscrit (ou met à jour) l'écriture d'un paiement, repérée par sa référence.
     * Les boosts sont encaissés au lancement puis consommés peu à peu : leur ligne est complétée au fil du temps,
     * d'où la mise à jour plutôt qu'une nouvelle écriture, qui ferait un doublon.
     */
    public static function inscrire(string $source, string $reference, array $montants, ?int $payerId = null, ?int $payeeId = null): self
    {
        $ligne = static::firstOrNew(['source' => $source, 'reference' => $reference]);
        $ligne->fill($montants + [
            'payer_id' => $payerId,
            'payee_id' => $payeeId,
            'currency' => $ligne->currency ?? config('monetization.currency', 'XOF'),
        ]);
        $ligne->save();
        return $ligne;
    }
}
