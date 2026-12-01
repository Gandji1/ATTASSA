<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostMedia extends Model
{
    protected $fillable = [
        'post_id','type','path','thumbnail','original_name',
        'size','mime_type','duration','width','height','alt_text','sort_order',
    ];

    protected $casts = [
        'size'       => 'integer',
        'duration'   => 'integer',
        'width'      => 'integer',
        'height'     => 'integer',
        'sort_order' => 'integer',
    ];

    public function post() { return $this->belongsTo(Post::class); }

    public function getUrlAttribute(): string
    {
        if (str_starts_with($this->path, 'http')) return $this->path;
        return asset('storage/'.$this->path);
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        if (!$this->thumbnail) return null;
        if (str_starts_with($this->thumbnail, 'http')) return $this->thumbnail;
        return asset('storage/'.$this->thumbnail);
    }

    public function getDurationFormattedAttribute(): string
    {
        if (!$this->duration) return '0:00';
        $m = floor($this->duration / 60);
        $s = $this->duration % 60;
        return "{$m}:" . str_pad($s, 2, '0', STR_PAD_LEFT);
    }
}
