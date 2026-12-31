<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Reaction extends Model {
    protected $fillable = ['user_id','reactable_type','reactable_id','type'];
    protected static function booted(): void
    {
        // Les compteurs affichés ailleurs bougent aussitôt
        $signaler = function (Reaction $r) {
            if ($r->reactable_type === Post::class) app(\App\Services\Direct\CompteursDirects::class)->signaler((int) $r->reactable_id);
        };
        static::saved($signaler);
        static::deleted($signaler);
    }
    public function user()     { return $this->belongsTo(User::class); }
    public function reactable(){ return $this->morphTo(); }
}
