<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationRequest extends Model
{
    protected $fillable = ['user_id','document_type','document_path','status','admin_note','reviewed_at','reviewed_by'];
    protected $casts    = ['reviewed_at' => 'datetime'];

    public function user()       { return $this->belongsTo(User::class); }
    public function reviewedBy() { return $this->belongsTo(User::class,'reviewed_by'); }
}
