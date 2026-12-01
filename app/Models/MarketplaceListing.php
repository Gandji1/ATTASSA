<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class MarketplaceListing extends Model {
    use SoftDeletes;
    protected $fillable = ['user_id','title','description','category','price','currency','price_negotiable','condition','location_name','location_lat','location_lng','status','is_sponsored','views_count','saves_count','group_id'];
    protected $casts = ['price'=>'decimal:2','price_negotiable'=>'boolean','is_sponsored'=>'boolean','location_lat'=>'decimal:7','location_lng'=>'decimal:7'];
    public function seller()  { return $this->belongsTo(User::class,'user_id'); }
    public function images()  { return $this->hasMany(MarketplaceImage::class,'listing_id')->orderBy('sort_order'); }
    public function saves()   { return $this->hasMany(MarketplaceSave::class,'listing_id'); }
    public function offers()  { return $this->hasMany(MarketplaceOffer::class,'listing_id'); }
    public function group()   { return $this->belongsTo(Group::class); }
    public function getFirstImageUrlAttribute(): ?string { return $this->images->first()?->url; }
}
