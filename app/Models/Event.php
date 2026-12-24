<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model {
    use SoftDeletes;
    protected $fillable = ['user_id','eventable_type','eventable_id','title','slug','description','cover_photo','type','privacy','location_name','location_address','location_lat','location_lng','online_link','starts_at','ends_at','timezone','is_recurring','recurrence_rule','is_paid','ticket_price','ticket_currency','ticket_quantity','ticket_url','going_count','interested_count','invited_count','is_cancelled','cancelled_at','cancel_reason'];
    protected $casts = ['starts_at'=>'datetime','ends_at'=>'datetime','cancelled_at'=>'datetime','is_recurring'=>'boolean','is_paid'=>'boolean','is_cancelled'=>'boolean','ticket_price'=>'decimal:2','location_lat'=>'decimal:7','location_lng'=>'decimal:7'];
    public function organizer()     { return $this->belongsTo(User::class,'user_id'); }
    public function eventable()     { return $this->morphTo(); }
    public function guests()        { return $this->hasMany(EventGuest::class); }
    public function coOrganizers()  { return $this->hasMany(EventCoOrganizer::class); }
    public function posts()         { return $this->morphMany(Post::class,'postable'); }
    public function getRouteKeyName(): string { return 'slug'; }
    public function getCoverUrlAttribute(): ?string { return $this->cover_photo ? media_apercu($this->cover_photo, 'moyen') : asset('images/default-event.svg'); }
    public function userStatus(int $userId): ?string { return $this->guests()->where('user_id',$userId)->value('status'); }
    public function isGoing(int $userId): bool { return $this->guests()->where('user_id',$userId)->where('status','going')->exists(); }

    public function scopePublic($query) { return $query->where('privacy', 'public'); }

    /** Fin effective : `ends_at`, sinon 3 h après le début. */
    public function endsAt(): \Illuminate\Support\Carbon { return $this->ends_at ?? $this->starts_at->copy()->addHours(3); }
    public function isOver(): bool { return $this->endsAt()->isPast(); }
    public function hasStarted(): bool { return $this->starts_at->isPast(); }

    /** Billet à acheter avec le portefeuille (sinon : gratuit, ou billetterie externe via `ticket_url`). */
    public function needsTicket(): bool { return $this->is_paid && (float) $this->ticket_price > 0; }

    public function isOrganizer(int $userId): bool
    {
        return $this->user_id === $userId || $this->coOrganizers()->where('user_id', $userId)->exists();
    }

    /** Places occupées : participants confirmés. */
    public function spotsLeft(): ?int
    {
        return $this->ticket_quantity === null ? null : max(0, $this->ticket_quantity - $this->guests()->where('status', 'going')->count());
    }

    /** Recalcule les compteurs depuis les invités (source de vérité). */
    public function recount(): void
    {
        $c = $this->guests()->selectRaw("status, COUNT(*) n")->groupBy('status')->pluck('n', 'status');
        $this->forceFill([
            'going_count' => (int) ($c['going'] ?? 0), 'interested_count' => (int) ($c['interested'] ?? 0), 'invited_count' => (int) ($c['invited'] ?? 0),
        ])->saveQuietly();
    }

    /**
     * Événements qu'un utilisateur a le droit de voir : publics, à lui, à ses amis (privacy=friends),
     * ceux où il est invité / co-organisateur ; jamais ceux d'un compte bloqué (dans les deux sens).
     */
    public function scopeVisibleTo(Builder $q, User $viewer): Builder
    {
        if ($viewer->hasRole(['super-admin', 'admin', 'moderator'])) return $q;
        $id = $viewer->id;
        return $q->where(function ($w) use ($id) {
            $w->where('events.user_id', $id)
              ->orWhere(function ($o) use ($id) {
                  $o->whereNotIn('events.user_id', fn ($b) => $b->select('blocked_id')->from('user_blocks')->where('blocker_id', $id))
                    ->whereNotIn('events.user_id', fn ($b) => $b->select('blocker_id')->from('user_blocks')->where('blocked_id', $id))
                    ->where(function ($v) use ($id) {
                        $v->where('events.privacy', 'public')
                          ->orWhere(fn ($f) => $f->where('events.privacy', 'friends')->whereIn('events.user_id', User::friendIdsOf($id)))
                          ->orWhereIn('events.id', fn ($g) => $g->select('event_id')->from('event_guests')->where('user_id', $id))
                          ->orWhereIn('events.id', fn ($c) => $c->select('event_id')->from('event_co_organizers')->where('user_id', $id));
                    });
              });
        });
    }
}
