<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Push\PushTransport;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Notifications push du navigateur : envoi à tous les appareils abonnés d'un membre. */
class PushService
{
    public function __construct(private PushTransport $transport) {}

    public static function configured(): bool
    {
        return filled(config('webpush.public_key')) && filled(config('webpush.private_key'));
    }

    /**
     * @param  array{title:string, body:string, url?:string, tag?:string, icon?:string}  $data
     * @return int nombre d'appareils visés
     */
    public function send(User $user, array $data): int
    {
        if (! self::configured()) return 0;
        $subs = PushSubscription::where('user_id', $user->id)->get();
        if ($subs->isEmpty()) return 0;

        $payload = json_encode([
            'title' => mb_substr($data['title'], 0, 80),
            'body'  => mb_substr($data['body'], 0, 160),
            'url'   => $this->path($data['url'] ?? '/'),
            'tag'   => $data['tag'] ?? null,
            'icon'  => $data['icon'] ?? '/favicon.svg',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $expired = $this->transport->send(
                $subs->map(fn ($s) => ['endpoint' => $s->endpoint, 'p256dh' => $s->p256dh, 'auth' => $s->auth])->all(),
                $payload,
            );
        } catch (Throwable $e) {
            Log::warning('Envoi push impossible', ['erreur' => $e->getMessage()]);
            return 0;
        }
        if ($expired) PushSubscription::whereIn('endpoint_hash', array_map([PushSubscription::class, 'hashOf'], $expired))->delete();   // appareil désinscrit
        PushSubscription::where('user_id', $user->id)->update(['last_used_at' => now()]);
        return $subs->count() - count($expired);
    }

    /**
     * Push « nouveau message » aux participants qui ne sont pas actifs en ce moment, n'ont pas mis la conversation en
     * sourdine, n'ont pas coupé cette catégorie et ont au moins un appareil abonné.
     */
    public function notifyNewMessage(\App\Models\Conversation $conv, \App\Models\Message $message): int
    {
        if (! self::configured()) return 0;
        $sender = $message->sender ?? User::find($message->sender_id);
        if (! $sender) return 0;

        $texte = trim((string) $message->content);
        if ($texte === '') {
            $texte = match ($message->type) { 'image' => '📷 Photo', 'video' => '🎬 Vidéo', 'audio' => '🎤 Message vocal', 'gif' => 'GIF', 'file' => '📎 Fichier', default => 'Nouveau message' };
        }
        $titre = $conv->type === 'private' ? $sender->full_name : $sender->full_name.' · '.($conv->name ?: 'Groupe');

        $n = 0;
        $conv->participants()
            ->wherePivotNull('left_at')->wherePivot('is_muted', false)
            ->where('users.id', '!=', $sender->id)
            ->whereHas('pushSubscriptions')
            ->get()
            ->each(function (User $u) use ($conv, $titre, $texte, &$n) {
                $actif = $u->last_seen_at && $u->last_seen_at->gt(now()->subSeconds((int) config('webpush.online_window')));
                if ($actif || ! \App\Support\NotificationChannels::messagePushWanted($u)) return;
                \App\Jobs\SendPushNotificationJob::dispatch($u->id, ['title' => $titre, 'body' => $texte, 'url' => '/messages/'.$conv->id, 'tag' => 'conv-'.$conv->id]);
                $n++;
            });
        return $n;
    }

    /** Le service worker n'ouvre que des pages de ce site : on ne transmet qu'un chemin. */
    private function path(string $url): string
    {
        $p = parse_url($url);
        if ($p === false) return '/';
        $path = ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '').(isset($p['fragment']) ? '#'.$p['fragment'] : '');
        return str_starts_with($path, '/') ? $path : '/'.$path;
    }
}
