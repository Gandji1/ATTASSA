<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Report extends Model {
    public const REASONS = ['spam'=>'Spam','nudity'=>'Nudité','violence'=>'Violence','hate_speech'=>'Discours haineux','false_information'=>'Fausses informations','scam'=>'Arnaque','harassment'=>'Harcèlement','suicide'=>'Suicide / automutilation','other'=>'Autre'];
    protected $fillable = ['reporter_id','reportable_type','reportable_id','reason','description','status','reviewed_by','admin_note','reviewed_at','action_taken'];
    protected $casts = ['reviewed_at'=>'datetime'];
    public function reporter()   { return $this->belongsTo(User::class,'reporter_id'); }
    public function reportable() { return $this->morphTo()->withTrashed(); }
    public function reviewer()   { return $this->belongsTo(User::class,'reviewed_by'); }
}
