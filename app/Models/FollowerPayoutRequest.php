<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Demande de versement des gains liés aux abonnés, en attente de la validation de l'administration. */
class FollowerPayoutRequest extends Model
{
    protected $fillable = ['user_id','followers','followers_total','minutes','rate','amount','status','reason','reviewed_by','reviewed_at'];
    protected $casts = ['followers'=>'integer','followers_total'=>'integer','minutes'=>'integer','rate'=>'decimal:2','amount'=>'decimal:2','reviewed_at'=>'datetime'];

    public function user() { return $this->belongsTo(User::class); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
}
