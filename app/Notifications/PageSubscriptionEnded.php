<?php
namespace App\Notifications;
use App\Models\Page;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Abonnement payant arrivé à échéance sans renouvellement (solde insuffisant, annulation, page fermée). */
class PageSubscriptionEnded extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public Page $page, public string $reason = 'expired') {}
    public function via($n): array { return ['database']; }
    public function preferenceKey(): string { return 'payments'; }
    public function toArray($n): array {
        $msg = $this->reason === 'insufficient_funds'
            ? "Votre abonnement à {$this->page->name} n'a pas pu être renouvelé : solde insuffisant."
            : "Votre abonnement à {$this->page->name} est terminé.";
        return ['type'=>'page_subscription_ended','message'=>$msg,'page_id'=>$this->page->id,'url'=>"/pages/{$this->page->slug}"];
    }
}
