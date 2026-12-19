<?php
namespace App\Notifications;

use App\Models\MarketplaceOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Étape d'une vente sécurisée Marketplace, vue par l'acheteur ou le vendeur. */
class MarketplaceOrderUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param string $event paid|delivered|released|refunded|disputed|reply|resolved_release|resolved_refund|reminder  @param string $role buyer|seller */
    public function __construct(public MarketplaceOrder $order, public string $event, public string $role) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function preferenceKey(): string { return 'payments'; }

    public function toArray($n): array
    {
        $o = $this->order;
        $t = $o->listing?->title ?? 'votre article';
        $f = fn ($v) => number_format((float) $v, 0, ',', ' ').' XOF';
        $message = match ([$this->event, $this->role]) {
            ['paid', 'seller']             => "🛡️ Paiement sécurisé de {$f($o->amount)} reçu pour « {$t} ». Remettez l'article puis confirmez la remise.",
            ['paid', 'buyer']              => "🛡️ Paiement de {$f($o->amount)} effectué pour « {$t} ». L'argent est gardé en sécurité jusqu'à votre confirmation.",
            ['delivered', 'buyer']         => "📦 Le vendeur indique avoir remis « {$t} ». Confirmez la réception, ou signalez un problème avant la libération automatique.",
            ['delivered', 'seller']        => "📦 Remise enregistrée pour « {$t} ». Vous serez payé à la confirmation de l'acheteur ou automatiquement sous peu.",
            ['released', 'seller']         => "✅ Vente terminée : {$f($o->seller_amount)} crédités sur votre portefeuille pour « {$t} ».",
            ['released', 'buyer']          => "✅ Achat terminé pour « {$t} ». Merci d'avoir utilisé le paiement sécurisé Attasa.",
            ['refunded', 'buyer']          => "↩️ Vous êtes remboursé de {$f($o->amount)} pour « {$t} ».",
            ['refunded', 'seller']         => "↩️ La vente de « {$t} » est annulée : l'acheteur a été remboursé.",
            ['disputed', 'seller']         => "⚠️ Litige ouvert sur « {$t} ». Les fonds sont bloqués ; répondez depuis « Mes commandes ».",
            ['disputed', 'buyer']          => "⚠️ Votre litige sur « {$t} » est enregistré. Les fonds sont bloqués jusqu'à la décision d'Attasa.",
            ['reply', 'buyer']             => "💬 Le vendeur a répondu à votre litige sur « {$t} ».",
            ['resolved_release', 'seller'] => "⚖️ Litige tranché en votre faveur pour « {$t} » : {$f($o->seller_amount)} crédités.",
            ['resolved_release', 'buyer']  => "⚖️ Litige sur « {$t} » tranché : le vendeur est payé.",
            ['resolved_refund', 'buyer']   => "⚖️ Litige tranché en votre faveur : {$f($o->amount)} remboursés pour « {$t} ».",
            ['resolved_refund', 'seller']  => "⚖️ Litige sur « {$t} » tranché : l'acheteur est remboursé.",
            ['reminder', 'seller']         => "⏰ Pensez à remettre « {$t} » : sans remise, l'acheteur sera remboursé automatiquement.",
            default                        => "Mise à jour de votre vente sécurisée « {$t} ».",
        };
        $other = $this->role === 'buyer' ? $o->seller : $o->buyer;
        return [
            'type' => 'marketplace_order', 'event' => $this->event, 'message' => $message,
            'order_id' => $o->id, 'listing_id' => $o->listing_id, 'amount' => (float) $o->amount,
            'sender_id' => $other?->id, 'sender_avatar' => $other?->avatar_url,
            'url' => '/marketplace/orders',
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
