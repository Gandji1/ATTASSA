<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un camp d'un match en direct : la personne et le total des cadeaux qu'elle a reçus pendant le match. */
class LiveBattleSide extends Model
{
    protected $table = 'live_battle_sides';
    protected $fillable = ['battle_id', 'user_id', 'score'];

    public function battle() { return $this->belongsTo(LiveBattle::class, 'battle_id'); }
    public function user()   { return $this->belongsTo(User::class); }
}
