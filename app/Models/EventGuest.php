<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class EventGuest extends Model {
    protected $fillable = ['event_id','user_id','status','invited_by','ticket_paid','ticket_reference','ticket_amount','ticket_settled_at','ticket_refunded_at'];
    protected $casts = ['ticket_paid'=>'boolean','ticket_amount'=>'decimal:2','ticket_settled_at'=>'datetime','ticket_refunded_at'=>'datetime'];
    public function event()     { return $this->belongsTo(Event::class); }
    public function user()      { return $this->belongsTo(User::class); }
    public function invitedBy() { return $this->belongsTo(User::class,'invited_by'); }
}
