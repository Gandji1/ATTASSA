<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdPixelEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['ad_pixel_id', 'event', 'url', 'value', 'currency', 'visitor_hash', 'ad_id'];
    protected $casts    = ['value' => 'decimal:2'];

    public function pixel() { return $this->belongsTo(AdPixel::class, 'ad_pixel_id'); }
    public function ad()    { return $this->belongsTo(Ad::class); }
}
