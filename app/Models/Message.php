<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Message extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'conversation_id','sender_id','reply_to_id','forwarded_from_id',
        'type','content','attachment','attachment_name','attachment_size',
        'duration','gif_url','sticker_url',
        'is_ephemeral','expires_at','scheduled_at','sent_at','is_deleted_for_all',
        'meta','edited_at','client_id',
    ];

    protected $casts = [
        'is_ephemeral'      => 'boolean',
        'is_deleted_for_all'=> 'boolean',
        'expires_at'        => 'datetime',
        'scheduled_at'      => 'datetime',
        'sent_at'           => 'datetime',
        'meta'              => 'array',
        'edited_at'         => 'datetime',
    ];

    protected $appends = ['attachment_url'];

    /** Tout nouveau message (messagerie, offre Marketplace, vœu, réponse à une story…) prévient ses destinataires : un seul endroit. */
    protected static function booted(): void
    {
        // Messages éphémères : la durée choisie pour la discussion s'applique à tout ce qu'on y écrit
        static::creating(function (Message $m) {
            if ($m->is_ephemeral || in_array($m->type, \App\Services\Messaging\Messagerie::INFOS, true)) return;
            $secondes = (int) Conversation::whereKey($m->conversation_id)->value('ephemeral_seconds');
            if ($secondes > 0) { $m->is_ephemeral = true; $m->expires_at = now()->addSeconds($secondes); }
        });

        static::created(function (Message $m) {
            if (in_array($m->type, \App\Services\Messaging\Messagerie::INFOS, true)) return;
            if ($m->scheduled_at && $m->scheduled_at->isFuture()) return;
            try {
                if ($conv = $m->conversation) app(\App\Services\PushService::class)->notifyNewMessage($conv, $m);
            } catch (\Throwable $e) {
                report($e);   // une alerte qui échoue ne doit jamais empêcher l'envoi du message
            }
        });
    }

    // ─── Relations ────────────────────────────────────────────────────────────
    public function conversation()  { return $this->belongsTo(Conversation::class); }
    public function sender()        { return $this->belongsTo(User::class, 'sender_id'); }
    public function replyTo()       { return $this->belongsTo(Message::class, 'reply_to_id'); }
    public function forwardedFrom() { return $this->belongsTo(Message::class, 'forwarded_from_id'); }
    public function reactions()     { return $this->hasMany(MessageReaction::class); }
    public function reads()         { return $this->hasMany(MessageRead::class); }
    public function deletions()     { return $this->hasMany(MessageDeletion::class); }
    public function pinnedIn()      { return $this->hasMany(PinnedMessage::class); }
    public function deliveries()    { return $this->hasMany(MessageDelivery::class); }
    public function pollVotes()     { return $this->hasMany(MessagePollVote::class); }

    /** Le chemin d'un fichier à vue unique ne sort jamais du serveur. */
    public function toArray()
    {
        $t = parent::toArray();
        if (($t['meta']['kind'] ?? null) === 'unique') unset($t['meta']['path']);

        return $t;
    }

    // ─── Accessors ────────────────────────────────────────────────────────────
    public function getAttachmentUrlAttribute(): ?string
    {
        return $this->attachment ? media_url($this->attachment) : null;
    }

    public function getDurationFormattedAttribute(): string
    {
        if (!$this->duration) return '0:00';
        $m = floor($this->duration / 60);
        $s = $this->duration % 60;
        return "{$m}:" . str_pad($s, 2, '0', STR_PAD_LEFT);
    }

    // ─── Scopes ───────────────────────────────────────────────────────────────
    public function scopeVisibleTo($query, int $userId)
    {
        return $query
            ->where('is_deleted_for_all', false)
            ->whereDoesntHave('deletions', fn($q) => $q->where('user_id', $userId));
    }

    public function scopeScheduled($query)
    {
        return $query->whereNotNull('scheduled_at')->where('scheduled_at', '>', now());
    }
}
