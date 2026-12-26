<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Distribution d'un message à un destinataire (et, pour les vocaux et vues uniques, écoute ou ouverture). */
class MessageDelivery extends Model
{
    public $timestamps = false;

    protected $fillable = ['message_id', 'user_id', 'delivered_at', 'played_at', 'opened_at'];

    protected $casts = ['delivered_at' => 'datetime', 'played_at' => 'datetime', 'opened_at' => 'datetime'];
}
