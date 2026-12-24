<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PostBoost extends Model {
    protected $fillable = ['post_id','user_id','campaign_id','budget','currency','duration_days','duration_minutes','audience','objective','reach_goal','topups_count','status','starts_at','ends_at','reach','impressions','clicks','spent','revenue_booked','budget_held','rejection_reason','refunded_at','paused_at','auto_approved','whatsapp_number','whatsapp_message','whatsapp_clicks','listing_id'];
    protected $casts = ['topups_count'=>'integer','reach_goal'=>'integer','budget'=>'decimal:2','spent'=>'decimal:4','revenue_booked'=>'decimal:4','budget_held'=>'decimal:2','refunded_at'=>'datetime','paused_at'=>'datetime','auto_approved'=>'boolean','audience'=>'array','starts_at'=>'datetime','ends_at'=>'datetime'];
    /** Lien WhatsApp direct (wa.me) vers l'annonceur, avec un message d'accueil ; null si aucun numéro n'est configuré. */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->whatsapp_number);
        if ($digits === '') return null;
        $texte = $this->whatsapp_message ?: 'Bonjour, je vous écris depuis votre publication sur '.config('app.name').'.';
        $texte .= "\n".($this->listing_id ? route('marketplace.show', $this->listing_id) : url('/posts/'.$this->post_id));
        return 'https://wa.me/'.$digits.'?text='.rawurlencode($texte);
    }
    /** Durée en minutes (les anciens boosts n'ont que des jours). */
    public function durationMinutes(): int { return (int) ($this->duration_minutes ?: ((int) $this->duration_days) * 1440); }

    /** « 30 min », « 3 h », « 7 jours ». */
    public function durationLabel(): string
    {
        $m = $this->durationMinutes();
        if ($m < 60) return $m.' min';
        if ($m < 1440) return rtrim(rtrim(number_format($m / 60, 1, ',', ''), '0'), ',').' h';
        $j = $m / 1440;
        $j = floor($j) == $j ? (int) $j : round($j, 1);
        return $j.' jour'.($j > 1 ? 's' : '');
    }
    public function post()     { return $this->belongsTo(Post::class)->withTrashed(); }
    public function listing()  { return $this->belongsTo(MarketplaceListing::class, 'listing_id')->withTrashed(); }
    public const LIVE = ['active', 'paused', 'pending_review'];

    protected static function booted(): void
    {
        // Le boost d'une annonce Marketplace est ce qui la fait paraître dans le fil : dès qu'il s'arrête, la carte quitte le fil.
        static::saved(function (PostBoost $b) {
            if (! $b->listing_id || ! $b->wasChanged('status') || in_array($b->status, self::LIVE, true)) return;
            $annonce = MarketplaceListing::withTrashed()->find($b->listing_id);
            if ($annonce) app(\App\Services\FeedAnnouncementService::class)->publishSafely($annonce);
        });
    }
    public function user()     { return $this->belongsTo(User::class); }
    public function campaign() { return $this->belongsTo(AdCampaign::class); }
}
