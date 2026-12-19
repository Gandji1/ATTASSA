<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class GroupSection extends Model {
    protected $fillable = ['group_id','name','description','sort_order'];
    public function group() { return $this->belongsTo(Group::class); }
    public function posts() { return $this->hasMany(Post::class, 'group_section_id'); }
}
