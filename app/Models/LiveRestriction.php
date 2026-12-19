<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Sanction d'un spectateur dans un live : « mute » (ne peut plus écrire) ou « kick » (expulsé). */
class LiveRestriction extends Model {
    protected $fillable = ['live_id','user_id','type','by_user_id','expires_at'];
    protected $casts = ['expires_at' => 'datetime'];
    public function scopeActive(Builder $q): Builder {
        return $q->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
    public function user() { return $this->belongsTo(User::class); }
}
