<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Montage de reel en cours : l'assemblage (duo, collage, son, effets) se fait en tâche de fond, le reel naît à la fin. */
class ReelDraft extends Model
{
    protected $fillable = ['user_id', 'mode', 'original_reel_id', 'sound_id', 'clip_path', 'params', 'status', 'error', 'reel_id'];
    protected $casts = ['params' => 'array'];

    public function user()         { return $this->belongsTo(User::class); }
    public function originalReel() { return $this->belongsTo(Reel::class, 'original_reel_id'); }
    public function sound()        { return $this->belongsTo(Sound::class); }
    public function reel()         { return $this->belongsTo(Reel::class); }
}
