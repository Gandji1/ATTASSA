<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un sticker ou un GIF : d'un pack (fourni ou ajouté par l'administration) ou créé par un membre. */
class Sticker extends Model
{
    protected $fillable = ['pack_id', 'owner_id', 'kind', 'path', 'label'];

    public function pack() { return $this->belongsTo(StickerPack::class, 'pack_id'); }
    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }

    /**
     * Adresse enregistrée dans les messages et commentaires. Relative au site dès que possible : elle reste valable
     * si le nom de domaine change.
     */
    public function getUrlAttribute(): string
    {
        if (str_starts_with($this->path, '/')) return $this->path;
        $url = media_url($this->path);
        $site = rtrim(asset(''), '/');

        return str_starts_with($url, $site.'/') ? substr($url, strlen($site)) : $url;
    }

    public function fiche(): array
    {
        return ['id' => $this->id, 'url' => $this->url, 'kind' => $this->kind, 'label' => $this->label, 'mien' => $this->owner_id !== null];
    }
}
