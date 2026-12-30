<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Message écrit par un administrateur et envoyé à tous les membres (ou à ceux d'un pays), chacun avec son nom. */
class Diffusion extends Model
{
    protected $fillable = ['sender_id', 'author_id', 'content', 'country', 'greet', 'total', 'sent', 'last_user_id', 'finished_at'];

    protected $casts = ['greet' => 'boolean', 'total' => 'integer', 'sent' => 'integer', 'last_user_id' => 'integer', 'finished_at' => 'datetime'];

    public function author() { return $this->belongsTo(User::class, 'author_id'); }

    /** Membres concernés : comptes actifs et non bannis (le compte qui écrit excepté). */
    public static function destinataires(int $senderId, ?string $country)
    {
        return User::query()->where('is_active', true)->where('is_banned', false)->where('id', '!=', $senderId)
            ->when($country, fn ($q) => $q->where('country', $country));
    }

    /** Le texte tel que ce membre le reçoit, avec son nom. */
    public function textePour(User $membre): string
    {
        $texte = strtr($this->content, ['{prenom}' => $membre->first_name, '{nom_complet}' => $membre->full_name, '{nom}' => $membre->last_name]);
        if (! $this->greet || preg_match('/\{(prenom|nom|nom_complet)\}/', $this->content)) return $texte;

        return trans('Bonjour :prenom,', ['prenom' => $membre->first_name], $membre->language ?: 'fr')."\n\n".$texte;
    }
}
