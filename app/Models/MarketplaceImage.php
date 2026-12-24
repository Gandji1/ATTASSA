<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

/** Média d'une annonce : photo, ou vidéo courte (voir config('media.listing_video')). */
class MarketplaceImage extends Model {
    protected $fillable = ['listing_id','type','path','thumbnail','duration','sort_order'];
    protected $casts    = ['duration' => 'integer'];

    public function listing() { return $this->belongsTo(MarketplaceListing::class,'listing_id'); }

    public function getUrlAttribute(): string { return media_url($this->path) ?? ''; }

    /** Image à afficher dans une liste ou une galerie : version réduite (480 px), pas l'original. */
    public function getThumbnailUrlAttribute(): ?string
    {
        return $this->isVideo() ? media_url($this->thumbnail) : (media_apercu($this->path, 'vignette') ?? $this->url);
    }

    /** Photo en grand sur la page de l'annonce : 1080 px suffisent à un écran de téléphone. */
    public function getAffichageUrlAttribute(): string
    {
        return $this->isVideo() ? $this->url : (media_apercu($this->path, 'moyen') ?? $this->url);
    }

    public function isVideo(): bool { return $this->type === 'video'; }
}
