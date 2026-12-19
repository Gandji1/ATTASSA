<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserWarning extends Model
{
    protected $fillable = ['user_id','issued_by','reason','details','report_id'];

    public function user()     { return $this->belongsTo(User::class); }
    public function issuedBy() { return $this->belongsTo(User::class,'issued_by'); }
}
