<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Trace d'un choix de consentement (preuve) : insérée à chaque réponse, jamais modifiée. */
class CookieConsent extends Model
{
    public const POLICY_VERSION = '2026-1';
    public $timestamps = false;
    protected $fillable = ['user_id', 'visitor_id', 'policy_version', 'ads', 'ip_hash', 'user_agent', 'created_at'];
    protected $casts = ['ads' => 'boolean', 'created_at' => 'datetime'];
}
