<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PaymentMethod extends Model {
    protected $fillable = ['user_id','type','provider','token','last_four','brand','name','phone','account_number','email','is_default'];
    protected $hidden = ['token','account_number'];
    protected $appends = ['label','masked'];
    protected $casts = ['is_default'=>'boolean','account_number'=>'encrypted'];
    public function user() { return $this->belongsTo(User::class); }
    public function withdrawalRequests() { return $this->hasMany(WithdrawalRequest::class); }

    /** Nom lisible du moyen de paiement (« Orange Money », « Banque X »). */
    public function getLabelAttribute(): string
    {
        if ($this->type === 'mobile_money') {
            return config('monetization.withdrawal.mobile_money_providers.'.$this->provider) ?? ucfirst(str_replace('_', ' ', (string) $this->provider));
        }
        return $this->provider ?: ($this->brand ?: ucfirst((string) $this->type));
    }

    /** Identifiant partiellement masqué, affiché à l'écran (le numéro complet n'est connu que de l'administrateur qui paie). */
    public function getMaskedAttribute(): string
    {
        $v = $this->type === 'bank' ? (string) $this->account_number : (string) ($this->phone ?: $this->email);
        if ($this->last_four && $v === '') return '••••'.$this->last_four;
        return $v === '' ? '' : '••••'.mb_substr($v, -4);
    }
}
