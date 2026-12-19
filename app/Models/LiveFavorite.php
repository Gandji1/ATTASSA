<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

/** Un spectateur a mis ce live en favori. */
class LiveFavorite extends Model
{
    protected $fillable = ['live_id', 'user_id'];
    public function live() { return $this->belongsTo(Live::class); }
    public function user() { return $this->belongsTo(User::class); }
}
