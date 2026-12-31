<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StickerPack extends Model
{
    protected $fillable = ['name', 'slug', 'price', 'is_active', 'sort'];

    protected $casts = ['price' => 'integer', 'is_active' => 'boolean', 'sort' => 'integer'];

    public function stickers() { return $this->hasMany(Sticker::class, 'pack_id')->orderBy('id'); }
}
