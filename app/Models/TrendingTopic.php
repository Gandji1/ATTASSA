<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TrendingTopic extends Model {
    protected $fillable = ['topic','type','count','country_code','peaked_at'];
    protected $casts = ['peaked_at'=>'datetime'];
    public function scopeForCountry($q,$code) { return $q->where('country_code',$code)->orWhereNull('country_code'); }
}
