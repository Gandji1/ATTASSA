<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** Compte masqué du fil : on reste ami/abonné mais ses publications n'apparaissent plus. */
class MutedUser extends Model {
    protected $fillable = ['user_id','muted_user_id'];
    public function muted() { return $this->belongsTo(User::class, 'muted_user_id'); }
}
