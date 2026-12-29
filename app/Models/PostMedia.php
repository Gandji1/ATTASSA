<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostMedia extends Model
{
    protected $fillable = [
        'post_id','type','path','thumbnail','original_name',
        'size','mime_type','duration','trim_start','trim_end','width','height','alt_text','sort_order','path_origine','allegee_at','quality',
    ];

    /** La copie en qualité d'origine n'est jamais donnée au navigateur. */
    protected $hidden = ['path_origine'];

    /** Les cartes de publication lisent `url` / `thumbnail_url` sur la version tableau du média. */
    protected $appends = ['url', 'thumbnail_url'];

    protected $casts = [
        'size'       => 'integer',
        'duration'   => 'integer',
        'width'      => 'integer',
        'height'     => 'integer',
        'sort_order' => 'integer',
        'allegee_at' => 'datetime',
    ];

    public function post() { return $this->belongsTo(Post::class); }

    public function getUrlAttribute(): string
    {
        if (str_starts_with($this->path, 'http')) return $this->path;
        return media_url($this->path) ?? '';
    }

    /**
     * Image à la taille réellement affichée dans le fil (WebP, 1080 px au plus).
     * L'original reste accessible par url (plein écran, téléchargement) : ici on évite
     * de faire payer au membre une photo cinq fois plus lourde que ce que son écran montre.
     */
    public function getAffichageUrlAttribute(): string
    {
        if ($this->type !== 'image' || str_starts_with($this->path, 'http')) return $this->url;
        return media_apercu($this->path, 'moyen') ?? $this->url;
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        if (!$this->thumbnail) return null;
        if (str_starts_with($this->thumbnail, 'http')) return $this->thumbnail;
        return media_url($this->thumbnail);
    }

    public function getDurationFormattedAttribute(): string
    {
        if (!$this->duration) return '0:00';
        $m = floor($this->duration / 60);
        $s = $this->duration % 60;
        return "{$m}:" . str_pad($s, 2, '0', STR_PAD_LEFT);
    }
}
