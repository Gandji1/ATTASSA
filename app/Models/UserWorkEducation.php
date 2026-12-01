<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class UserWorkEducation extends Model {
    protected $table = 'user_work_education';
    protected $fillable = ['user_id','type','organization','position_or_degree','location','start_date','end_date','is_current','description','privacy'];
    protected $casts = ['start_date'=>'date','end_date'=>'date','is_current'=>'boolean'];
    public function user() { return $this->belongsTo(User::class); }
}
