<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SystemAnnouncement extends Model {
    protected $fillable = ['title','content','type','is_active','starts_at','ends_at','created_by'];
    protected $casts = ['is_active'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime'];
    public function creator() { return $this->belongsTo(User::class,'created_by'); }
    public const TYPES = ['info' => 'Information', 'success' => 'Succès', 'warning' => 'Attention', 'danger' => 'Important'];
    public function scopeActive($q) { return $q->where('is_active',true)->where(fn($q2)=>$q2->whereNull('starts_at')->orWhere('starts_at','<=',now()))->where(fn($q2)=>$q2->whereNull('ends_at')->orWhere('ends_at','>=',now())); }
}
