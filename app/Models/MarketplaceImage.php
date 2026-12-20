<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

/** Média d'une annonce : photo, ou vidéo courte (voir config('media.listing_video')). */
class MarketplaceImage extends Model {
    protected $fillable = ['listing_id','type','path','thumbnail','duration','sort_order'];
    protected $casts    = ['duration' => 'integer'];

    public function listing() { return $this->belongsTo(MarketplaceListing::class,'listing_id'); }

    public function getUrlAttribute(): string { return media_url($this->path) ?? ''; }

    /** Image à afficher : la photo elle-même, ou l'aperçu de la vidéo. */
    public function getThumbnailUrlAttribute(): ?string
    {
        return $this->isVideo() ? media_url($this->thumbnail) : $this->url;
    }

    public function isVideo(): bool { return $this->type === 'video'; }
}
