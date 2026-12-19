<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AdPixel extends Model {
    protected $fillable = ['ad_account_id','name','pixel_id','token','events_count','last_event_at'];
    protected $hidden = ['token'];  // jamais exposé en JSON ; affiché uniquement à son propriétaire dans la page « Pixels »
    protected $casts = ['last_event_at'=>'datetime'];
    public function account() { return $this->belongsTo(AdAccount::class,'ad_account_id'); }
    public function events()  { return $this->hasMany(AdPixelEvent::class); }

    /** Identifiant public (collé dans le site de l'annonceur) + jeton secret (événements serveur). */
    public static function generateFor(AdAccount $account, string $name): self
    {
        return static::create([
            'ad_account_id' => $account->id,
            'name'          => $name,
            'pixel_id'      => 'px'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(18)),
            'token'         => \Illuminate\Support\Str::random(64),
        ]);
    }
}
