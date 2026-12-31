<?php

namespace App\Services\Messaging;

use App\Events\MessageSent;
use App\Events\MessagesDelivered;
use App\Models\Call;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Règles communes de la messagerie : ce que chacun voit, ce qui est arrivé chez qui, les messages d'information. */
class Messagerie
{
    /** Messages d'information (« Awa a ajouté Koffi », journal d'appel) : ni non lus, ni accusés. */
    public const INFOS = ['system', 'call_log'];

    public const MINUTES_POUR_MODIFIER = 15;

    /**
     * Messages d'une conversation tels que ce membre les voit. Un message supprimé pour tous reste à sa place
     * (« Ce message a été supprimé ») ; supprimé « pour moi », effacé avec la discussion ou éphémère expiré, il disparaît.
     */
    public function visibles(Conversation $conv, int $userId): Builder
    {
        $efface = (int) DB::table('conversation_participants')->where('conversation_id', $conv->id)->where('user_id', $userId)->value('cleared_upto');

        return $this->filtrer(Message::query()->where('messages.conversation_id', $conv->id), $userId)
            ->when($efface, fn ($q) => $q->where('messages.id', '>', $efface));
    }

    /** Les mêmes filtres, pour une requête portant sur plusieurs conversations. */
    public function filtrer(Builder $q, int $userId): Builder
    {
        return $q
            ->whereNotExists(fn ($d) => $d->selectRaw('1')->from('message_deletions as md')->whereColumn('md.message_id', 'messages.id')->where('md.user_id', $userId))
            ->where(fn ($w) => $w->where('messages.is_ephemeral', false)->orWhereNull('messages.expires_at')->orWhere('messages.expires_at', '>', now()))
            ->where(fn ($w) => $w->whereNull('messages.scheduled_at')->orWhere('messages.scheduled_at', '<=', now())->orWhere('messages.sender_id', $userId));
    }

    /** Messages non lus par conversation (les informations et les messages effacés ne comptent pas). */
    public function nonLus(int $userId, ?array $conversations = null): Collection
    {
        return $this->filtrer(Message::query(), $userId)
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', $userId))
            ->whereNull('cp.left_at')
            ->when($conversations !== null, fn ($q) => $q->whereIn('messages.conversation_id', $conversations))
            ->where('messages.sender_id', '!=', $userId)
            ->where('messages.is_deleted_for_all', false)
            ->whereNotIn('messages.type', self::INFOS)
            ->whereColumn('messages.id', '>', 'cp.cleared_upto')
            ->where(fn ($q) => $q->whereNull('cp.last_read_at')->orWhereColumn('messages.created_at', '>', 'cp.last_read_at'))
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, count(*) as n')
            ->get()->pluck('n', 'conversation_id');
    }

    /**
     * L'application de ce membre vient de se manifester : tout ce qui lui était destiné est « distribué ».
     * Appelé à chaque relevé des non-lus, à l'ouverture de la messagerie et à la réception d'une notification.
     */
    public function distribuer(int $userId): void
    {
        $lignes = DB::table('messages')
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', $userId))
            ->whereNull('cp.left_at')
            ->whereColumn('messages.id', '>', 'cp.delivered_upto')
            ->whereNull('messages.deleted_at')
            ->orderBy('messages.id')->limit(500)
            ->get(['messages.id', 'messages.conversation_id', 'messages.sender_id', 'messages.type']);
        if ($lignes->isEmpty()) return;

        $maintenant = now();
        foreach ($lignes->groupBy('conversation_id') as $conversation => $messages) {
            $recus = $messages->filter(fn ($m) => (int) $m->sender_id !== $userId && ! in_array($m->type, self::INFOS, true))->pluck('id')->all();
            if ($recus) {
                MessageDelivery::insertOrIgnore(array_map(fn ($id) => ['message_id' => $id, 'user_id' => $userId, 'delivered_at' => $maintenant], $recus));
                rescue(fn () => broadcast(new MessagesDelivered((int) $conversation, $userId, $recus, $maintenant->toIso8601String())), report: false);
            }
            DB::table('conversation_participants')->where('conversation_id', $conversation)->where('user_id', $userId)->update(['delivered_upto' => $messages->max('id')]);
        }
    }

    /** « sent » (une coche), « delivered » (deux grises) ou « read » (deux bleues) pour un message qu'on a envoyé. */
    public function statut(Message $m, Conversation $conv): string
    {
        $destinataires = $conv->participants->filter(fn (User $u) => $u->id !== $m->sender_id && ! $u->pivot->left_at
            && (! $u->pivot->joined_at || $m->created_at >= \Illuminate\Support\Carbon::parse($u->pivot->joined_at)->subMinute()))->pluck('id');
        if ($destinataires->isEmpty()) return 'sent';
        $lus = $m->reads->pluck('user_id');
        if ($destinataires->diff($lus)->isEmpty()) return 'read';

        return $destinataires->diff($lus->merge($m->deliveries->pluck('user_id')))->isEmpty() ? 'delivered' : 'sent';
    }

    /** Message d'information dans le fil de la discussion (groupe, épingle, messages éphémères…). */
    public function information(Conversation $conv, int $auteur, string $texte, array $meta = []): Message
    {
        $m = $conv->messages()->create(['sender_id' => $auteur, 'type' => 'system', 'content' => $texte, 'meta' => $meta ?: null, 'sent_at' => now()]);
        rescue(fn () => broadcast(new MessageSent($m)), report: false);

        return $m;
    }

    /** Un appel terminé, manqué ou refusé laisse sa trace dans la conversation. */
    public function journalAppel(Call $call): void
    {
        $conv = $call->conversation;
        if (! $conv || $call->is_room || ! in_array($call->status, ['ended', 'missed', 'declined'], true)) return;
        $repere = 'appel:'.$call->id;
        if (Message::where('conversation_id', $conv->id)->where('client_id', $repere)->exists()) return;

        $m = $conv->messages()->create([
            'sender_id' => $call->initiator_id, 'type' => 'call_log', 'client_id' => $repere,
            'content'   => ($call->type === 'video' ? 'Appel vidéo' : 'Appel vocal').($call->status === 'ended' ? '' : ($call->status === 'declined' ? ' refusé' : ' manqué')),
            'meta'      => ['call_id' => $call->id, 'call_type' => $call->type, 'status' => $call->status, 'duration' => (int) $call->duration],
            'sent_at'   => now(),
        ]);
        rescue(fn () => broadcast(new MessageSent($m)), report: false);
    }

    /** Texte d'une ligne pour les aperçus (liste des discussions, réponses, épingles). */
    public static function apercu(Message $m): string
    {
        if ($m->is_deleted_for_all) return '🚫 Message supprimé';
        $meta = $m->meta ?? [];
        $duree = $m->duration ? ' ('.intdiv($m->duration, 60).':'.str_pad((string) ($m->duration % 60), 2, '0', STR_PAD_LEFT).')' : '';

        return match (true) {
            ($meta['kind'] ?? null) === 'unique'   => '👁 '.(($meta['media'] ?? '') === 'video' ? 'Vidéo' : 'Photo').' à vue unique',
            ($meta['kind'] ?? null) === 'poll'     => '📊 '.($meta['question'] ?? 'Sondage'),
            ($meta['kind'] ?? null) === 'location' => '📍 Position',
            ($meta['kind'] ?? null) === 'contact'  => '👤 '.($meta['name'] ?? 'Contact'),
            $m->type === 'call_log' => '📞 '.$m->content,
            $m->type === 'image'    => '📷 '.($m->content ?: 'Photo'),
            $m->type === 'video'    => '🎬 '.($m->content ?: 'Vidéo'),
            $m->type === 'audio'    => '🎤 Message vocal'.$duree,
            $m->type === 'gif'      => 'GIF',
            $m->type === 'sticker'  => '💟 Sticker',
            $m->type === 'file'     => '📎 '.($m->content ?: ($m->attachment_name ?: 'Fichier')),
            default                 => (string) $m->content,
        };
    }
}
