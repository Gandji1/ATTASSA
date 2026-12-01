<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MarketplaceImage extends Model {
    protected $fillable = ['listing_id','path','sort_order'];
    public function listing() { return $this->belongsTo(MarketplaceListing::class,'listing_id'); }
    public function getUrlAttribute(): string { return asset('storage/'.$this->path); }
}
