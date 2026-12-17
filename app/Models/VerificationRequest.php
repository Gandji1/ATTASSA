<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Demande de badge « compte vérifié » (profil ou page). Les pièces sont sur le disque privé. */
class VerificationRequest extends Model
{
    public const CATEGORIES = [
        'public_figure' => 'Personnalité publique',
        'creator'       => 'Créateur de contenu',
        'journalist'    => 'Journaliste / média',
        'business'      => 'Entreprise / marque',
        'organization'  => 'Organisation / association',
        'other'         => 'Autre',
    ];

    protected $fillable = ['verifiable_type','verifiable_id','category','reason','documents','status','reviewed_by','admin_note','reviewed_at'];
    protected $casts = ['documents' => 'array', 'reviewed_at' => 'datetime'];

    public function verifiable() { return $this->morphTo(); }
    public function reviewedBy() { return $this->belongsTo(User::class, 'reviewed_by'); }
    /** Compatibilité : le demandeur est le membre lui-même. */
    public function user()       { return $this->belongsTo(User::class, 'verifiable_id'); }
}
