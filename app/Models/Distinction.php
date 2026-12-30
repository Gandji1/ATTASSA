<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un membre mis à l'honneur par le système (meilleur de la semaine). */
class Distinction extends Model
{
    protected $fillable = ['published_on', 'user_id', 'views', 'seconds', 'revenue', 'score', 'visible_from', 'visible_until'];

    protected $casts = [
        'published_on'  => 'date',
        'visible_from'  => 'datetime',
        'visible_until' => 'datetime',
        'views'         => 'integer',
        'seconds'       => 'integer',
        'revenue'       => 'decimal:2',
        'score'         => 'decimal:2',
    ];

    public function user() { return $this->belongsTo(User::class); }
}
