<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Une commission encaissée par la plateforme sur un paiement entre membres (voir Wallet::transfer). */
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
        'boost_publication' => 'Boosts de publications',
        'publicite'        => 'Campagnes publicitaires',
        'credit_offert'    => 'Crédits offerts (dépense)',
    ];

    public function payer() { return $this->belongsTo(User::class, 'payer_id'); }
    public function payee() { return $this->belongsTo(User::class, 'payee_id'); }
}
