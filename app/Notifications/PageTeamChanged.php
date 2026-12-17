<?php
namespace App\Notifications;
use App\Models\Page;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Ajout, changement de rôle ou retrait dans l'équipe d'une page. */
class PageTeamChanged extends Notification implements ShouldQueue {
    use Queueable;
    private const LABELS = ['admin'=>'administrateur','editor'=>'éditeur','moderator'=>'modérateur','advertiser'=>'annonceur','analyst'=>'analyste'];
    public function __construct(public Page $page, public ?string $role) {}
    public function via($n): array { return ['database']; }
    public function toArray($n): array {
        $msg = $this->role
            ? "Vous êtes maintenant ".(self::LABELS[$this->role] ?? $this->role)." de la page {$this->page->name}"
            : "Vous ne faites plus partie de l'équipe de la page {$this->page->name}";
        return ['type'=>'page_team','message'=>$msg,'page_id'=>$this->page->id,'url'=>$this->role ? "/pages/{$this->page->slug}" : '/pages'];
    }
}
