<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PostBoost extends Model {
    protected $fillable = ['post_id','user_id','campaign_id','budget','currency','duration_days','audience','status','starts_at','ends_at','reach','impressions','clicks','spent','budget_held','rejection_reason','refunded_at','paused_at','auto_approved','whatsapp_number','whatsapp_message','whatsapp_clicks'];
    protected $casts = ['budget'=>'decimal:2','spent'=>'decimal:4','budget_held'=>'decimal:2','refunded_at'=>'datetime','paused_at'=>'datetime','auto_approved'=>'boolean','audience'=>'array','starts_at'=>'datetime','ends_at'=>'datetime'];
    /** Lien WhatsApp direct (wa.me) vers l'annonceur, avec un message d'accueil ; null si aucun numéro n'est configuré. */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->whatsapp_number);
        if ($digits === '') return null;
        $texte = $this->whatsapp_message ?: 'Bonjour, je vous écris depuis votre publication sur '.config('app.name').'.';
        $texte .= "\n".url('/posts/'.$this->post_id);
        return 'https://wa.me/'.$digits.'?text='.rawurlencode($texte);
    }
    public function post()     { return $this->belongsTo(Post::class); }
    public function user()     { return $this->belongsTo(User::class); }
    public function campaign() { return $this->belongsTo(AdCampaign::class); }
}
