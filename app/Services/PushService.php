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
            // Appels : type, liens « Décrocher » / « Refuser » et libellés des boutons
        ] + array_intersect_key($data, array_flip(['kind', 'answer', 'refuse', 'actions'])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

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
     * Prévient les participants d'un nouveau message :
     *  1) alerte en temps réel sur leur canal personnel (pastille, toast, notification du système), quelle que soit la page ouverte ;
     *  2) push sur leurs appareils abonnés s'ils ne sont pas actifs en ce moment.
     * Ni l'un ni l'autre pour qui a mis la conversation en sourdine, quitté la conversation ou coupé la catégorie « messages ».
     * @return int nombre de personnes prévenues
     */
    public function notifyNewMessage(\App\Models\Conversation $conv, \App\Models\Message $message): int
    {
        $sender = $message->sender ?? User::find($message->sender_id);
        if (! $sender) return 0;

        $texte = trim((string) $message->content);
        if ($texte === '' || isset($message->meta['kind'])) {
            $texte = \App\Services\Messaging\Messagerie::apercu($message) ?: 'Nouveau message';
        }
        // Être mentionné dans un groupe prévient même si la discussion est en sourdine
        $mentions = $message->meta['mentions'] ?? [];
        $titre = $conv->type === 'private' ? $sender->full_name : $sender->full_name.' · '.($conv->name ?: 'Groupe');
        $push = self::configured();

        $n = 0;
        $conv->participants()
            ->wherePivotNull('left_at')
            ->where(fn ($q) => $q->where('conversation_participants.is_muted', false)
                ->orWhere('conversation_participants.muted_until', '<=', now())
                ->orWhereIn('users.id', $mentions))
            ->where('users.id', '!=', $sender->id)
            ->withCount('pushSubscriptions')
            ->get()
            ->each(function (User $u) use ($conv, $message, $sender, $titre, $texte, $push, &$n) {
                if (! \App\Support\NotificationChannels::messagePushWanted($u)) return;
                $n++;
                \App\Events\NewMessageAlert::dispatch($u->id, [
                    'conversation_id' => $conv->id, 'message_id' => $message->id, 'title' => mb_substr($titre, 0, 80),
                    'body' => mb_substr($texte, 0, 160), 'avatar' => $sender->avatar_url, 'url' => '/messages/'.$conv->id,
                ]);
                if (! $push || $u->push_subscriptions_count < 1) return;
                $actif = $u->last_seen_at && $u->last_seen_at->gt(now()->subSeconds((int) config('webpush.online_window')));
                if ($actif) return;
                \App\Jobs\SendPushNotificationJob::dispatch($u->id, ['title' => $titre, 'body' => $texte, 'url' => '/messages/'.$conv->id, 'tag' => 'conv-'.$conv->id]);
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
