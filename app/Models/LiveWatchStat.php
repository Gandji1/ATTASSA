<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Temps regardé sur la rediffusion d'un live, agrégé par jour. */
class LiveWatchStat extends Model
{
    protected $fillable = ['live_id', 'owner_id', 'day', 'seconds', 'member_seconds', 'plays'];
    protected $casts = ['day' => 'date', 'seconds' => 'integer', 'member_seconds' => 'integer', 'plays' => 'integer'];

    public function live() { return $this->belongsTo(Live::class); }
}
