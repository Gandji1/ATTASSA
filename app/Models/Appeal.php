<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Appeal extends Model
{
    public const TYPES = ['ban' => 'Suspension / bannissement', 'content_removal' => 'Suppression de contenu', 'account_restriction' => 'Avertissement / restriction'];
    public const STATUSES = ['pending' => 'En attente', 'accepted' => 'Accepté', 'rejected' => 'Refusé'];

    protected $fillable = ['user_id', 'type', 'report_id', 'reason', 'evidence', 'status', 'admin_response', 'reviewed_by', 'reviewed_at'];
    protected $casts = ['reviewed_at' => 'datetime'];

    public function user()     { return $this->belongsTo(User::class); }
    public function report()   { return $this->belongsTo(Report::class); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
}
