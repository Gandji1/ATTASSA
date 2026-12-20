<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MarketplaceListing extends Model {
    use SoftDeletes;

    public const STATUSES = ['active' => 'En ligne', 'reserved' => 'Réservé', 'sold' => 'Vendu', 'archived' => 'Archivé'];

    protected $fillable = ['user_id','title','description','category','price','currency','price_negotiable','condition','location_name','location_lat','location_lng','status','is_sponsored','views_count','saves_count','group_id','sold_at','sold_to_id'];
    protected $casts = ['price'=>'decimal:2','price_negotiable'=>'boolean','is_sponsored'=>'boolean','location_lat'=>'decimal:7','location_lng'=>'decimal:7','sold_at'=>'datetime'];
    public function seller()  { return $this->belongsTo(User::class,'user_id'); }
    public function buyer()   { return $this->belongsTo(User::class,'sold_to_id'); }
    public function images()  { return $this->hasMany(MarketplaceImage::class,'listing_id')->orderBy('sort_order'); }
    public function saves()   { return $this->hasMany(MarketplaceSave::class,'listing_id'); }
    public function offers()  { return $this->hasMany(MarketplaceOffer::class,'listing_id'); }
    public function group()   { return $this->belongsTo(Group::class); }
    public function orders()  { return $this->hasMany(MarketplaceOrder::class, 'listing_id'); }
    /** Vente sécurisée en cours (argent en séquestre) : l'annonce ne peut plus être modifiée dans son statut. */
    public function openOrder(): ?MarketplaceOrder { return $this->orders()->whereIn('status', MarketplaceOrder::HELD)->latest('id')->first(); }
    /** Vignette de l'annonce : la première photo, ou l'aperçu de la vidéo. */
    public function getFirstImageUrlAttribute(): ?string { return $this->images->first()?->thumbnail_url; }

    /**
     * Annonces que $viewer a le droit de consulter.
     *
     * - le vendeur voit toujours les siennes (tous statuts) ; modération : tout ;
     * - les autres : jamais les annonces archivées ; « browse » = parcours (en ligne + réservées),
     *   sinon consultation directe d'un lien (les annonces vendues restent lisibles, marquées « Vendu ») ;
     * - blocages dans les deux sens ;
     * - annonce publiée dans un groupe : groupe public ou membre approuvé, groupe non banni.
     */
    public function scopeVisibleTo(Builder $query, User $viewer, bool $browse = false): Builder
    {
        if ($viewer->hasRole(['super-admin', 'admin', 'moderator'])) {
            return $query;
        }
        $id = $viewer->id;
        $statuses = $browse ? ['active', 'reserved'] : ['active', 'reserved', 'sold'];

        return $query->where(function ($q) use ($id, $statuses) {
            $q->where('marketplace_listings.user_id', $id)
              ->orWhere(function ($o) use ($id, $statuses) {
                  $o->whereIn('marketplace_listings.status', $statuses)
                    ->whereNotIn('marketplace_listings.user_id', fn ($b) => $b->select('blocked_id')->from('user_blocks')->where('blocker_id', $id))
                    ->whereNotIn('marketplace_listings.user_id', fn ($b) => $b->select('blocker_id')->from('user_blocks')->where('blocked_id', $id))
                    ->where(fn ($g) => $g->whereNull('marketplace_listings.group_id')
                        ->orWhereIn('marketplace_listings.group_id', Group::query()->where('is_banned', false)
                            ->where(fn ($w) => $w->where('privacy', 'public')
                                ->orWhereIn('id', GroupMember::where('user_id', $id)->where('status', 'approved')->select('group_id')))
                            ->select('id')));
              });
        });
    }

    public function isOwnedBy(?int $userId): bool { return $userId !== null && $this->user_id === $userId; }

    /** Source de vérité du compteur d'enregistrements. */
    public function recountSaves(): void
    {
        $this->forceFill(['saves_count' => $this->saves()->count()])->saveQuietly();
    }
}
