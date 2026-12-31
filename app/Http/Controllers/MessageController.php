<?php
namespace App\Http\Controllers;

use App\Events\MessageReactionChanged;
use App\Events\MessageSent;
use App\Events\MessagesRead;
use App\Events\MessageUpdated;
use App\Jobs\ApercuDeLienJob;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Models\PinnedMessage;
use App\Models\User;
use App\Services\Messaging\ApercuDeLien;
use App\Services\Messaging\Messagerie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MessageController extends Controller
{
    private const ATTACHMENT_MIMES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'video/*', 'audio/*',
        'application/pdf', 'text/plain', 'text/csv', 'application/zip',
        'application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    private const PAGE = 30;

    public function __construct(private Messagerie $messagerie) {}

    /**
     * Messages d'une conversation, du plus récent au plus ancien.
     * ?before=ID : la page précédente ; ?around=ID : autour d'un message (réponse citée, recherche) ; ?after=ID : la suite.
     */
    public function index(Conversation $conversation, Request $request)
    {
        abort_unless($conversation->hasActiveMember(Auth::id()), 403);
        $me = Auth::id();
        $base = fn () => $this->messagerie->visibles($conversation, $me)->with(self::relations());

        if ($request->filled('around')) {
            $id = $request->integer('around');
            $avant = $base()->where('messages.id', '<=', $id)->orderByDesc('messages.id')->limit(self::PAGE / 2 + 1)->get();
            $apres = $base()->where('messages.id', '>', $id)->orderBy('messages.id')->limit(self::PAGE)->get();

            return response()->json([
                'data' => $this->presenter($apres->reverse()->concat($avant)->values()),
                'has_more' => $avant->count() > self::PAGE / 2, 'has_newer' => $apres->count() === self::PAGE,
            ]);
        }
        if ($request->filled('after')) {
            $suite = $base()->where('messages.id', '>', $request->integer('after'))->orderBy('messages.id')->limit(self::PAGE)->get();

            return response()->json(['data' => $this->presenter($suite->reverse()->values()), 'has_newer' => $suite->count() === self::PAGE]);
        }
        if ($request->filled('before')) {
            $page = $base()->where('messages.id', '<', $request->integer('before'))->orderByDesc('messages.id')->limit(self::PAGE + 1)->get();

            return response()->json(['data' => $this->presenter($page->take(self::PAGE)->values()), 'has_more' => $page->count() > self::PAGE]);
        }

        $messages = $base()->orderByDesc('messages.created_at')->orderByDesc('messages.id')->paginate(self::PAGE);
        $this->presenter($messages->getCollection());

        return response()->json($messages);
    }

    private static function relations(): array
    {
        return ['sender', 'reactions:id,message_id,user_id,emoji', 'reads:id,message_id,user_id,read_at',
            'deliveries:id,message_id,user_id,delivered_at,played_at,opened_at', 'pollVotes:id,message_id,user_id,option', 'replyTo.sender'];
    }

    /** Ajuste chaque message à ce que ce membre a le droit d'en voir. */
    private function presenter($messages)
    {
        $me = Auth::user();
        $importants = DB::table('message_stars')->where('user_id', $me->id)->whereIn('message_id', $messages->pluck('id'))->pluck('message_id')->flip();
        foreach ($messages as $m) {
            $m->setAttribute('starred', $importants->has($m->id));
            // Réciprocité : qui a désactivé ses accusés de lecture ne voit pas ceux des autres.
            if ($me->show_read_receipts === false) $m->setRelation('reads', collect());
            if ($m->is_deleted_for_all) {
                $m->setAttribute('meta', null);
                $m->setRelation('reactions', collect())->setRelation('replyTo', null)->setRelation('pollVotes', collect());
            }
        }

        return $messages;
    }

    public function store(Request $request)
    {
        $request->validate([
            'conversation_id' => 'required|exists:conversations,id',
            'content'         => 'nullable|string|max:20000',
            'reply_to_id'     => 'nullable|exists:messages,id',
            'attachments'     => 'nullable|array|max:10',
            // Types autorisés : jamais de HTML, SVG, JavaScript ni exécutable (XSS stocké depuis le domaine du site).
            'attachments.*'   => ['file', 'max:102400', 'mimetypes:'.implode(',', self::ATTACHMENT_MIMES)],
            'gif_url'         => 'nullable|url:https|max:500',
            'sticker_id'      => 'nullable|integer',
            'type'            => 'in:text,image,video,audio,file,gif,sticker',
            'duration'        => 'nullable|integer|min:1|max:600',   // message vocal : durée en secondes
            'client_id'       => 'nullable|string|max:40|regex:/^[A-Za-z0-9_-]+$/',
            'kind'            => 'nullable|in:poll,location,contact',
            'poll_question'   => 'required_if:kind,poll|nullable|string|max:255',
            'poll_options'    => 'required_if:kind,poll|nullable|array|min:2|max:12',
            'poll_options.*'  => 'required|string|max:100|distinct',
            'poll_multiple'   => 'nullable|boolean',
            'lat'             => 'required_if:kind,location|nullable|numeric|between:-90,90',
            'lng'             => 'required_if:kind,location|nullable|numeric|between:-180,180',
            'contact_id'      => 'required_if:kind,contact|nullable|integer|exists:users,id',
            'view_once'       => 'nullable|boolean',
            'mentions'        => 'nullable|array|max:50',
            'mentions.*'      => 'integer',
        ]);

        $me = Auth::user();
        $conv = Conversation::findOrFail($request->conversation_id);
        abort_unless($conv->hasActiveMember($me->id), 403);
        // Dans une conversation privée, un blocage (dans un sens ou l'autre) coupe l'envoi
        if ($conv->type === 'private') {
            $other = $conv->participants()->where('users.id', '!=', $me->id)->first();
            abort_if($other && $me->isBlockedWith($other), 403, 'Vous ne pouvez plus échanger avec ce membre.');
        }
        abort_if($conv->type === 'group' && $conv->admins_only && ! $conv->isAdminOf($me->id), 403, 'Seuls les administrateurs peuvent écrire dans ce groupe.');
        abort_if($request->reply_to_id && ! Message::whereKey($request->reply_to_id)->where('conversation_id', $conv->id)->exists(), 422, 'Ce message n\'appartient pas à cette conversation.');

        // Un envoi répété après une coupure de réseau ne crée pas de doublon
        $repere = $request->input('client_id');
        if ($repere && ($deja = Message::where('conversation_id', $conv->id)->where('sender_id', $me->id)->where('client_id', $repere)->first())) {
            return response()->json($this->presenter(collect([$deja->load(self::relations())]))->first(), 200);
        }

        $kind = $request->input('kind');
        $sticker = $request->filled('sticker_id') ? app(\App\Services\Autocollants::class)->pourEnvoi($me, $request->integer('sticker_id')) : null;
        abort_if(! $kind && ! $sticker && ! $request->hasFile('attachments') && ! $request->gif_url && trim((string) $request->content) === '', 422, 'Le message est vide.');

        $filtre = app(\App\Services\WordFilterService::class);
        $contenu = $filtre->apply($request->content);
        $meta = [];
        $attachment = $attachmentName = $attachmentSize = $attachmentMime = null;

        if ($kind === 'poll') {
            $question = $filtre->apply(trim($request->poll_question));
            $meta = ['kind' => 'poll', 'question' => $question, 'multiple' => $request->boolean('poll_multiple'),
                'options' => array_values(array_map(fn ($o) => $filtre->apply(trim($o)), $request->poll_options))];
            $contenu = '📊 '.$question;
        } elseif ($kind === 'location') {
            $lat = round((float) $request->lat, 6);
            $lng = round((float) $request->lng, 6);
            $meta = ['kind' => 'location', 'lat' => $lat, 'lng' => $lng];
            $contenu = "📍 Ma position : https://www.openstreetmap.org/?mlat={$lat}&mlon={$lng}#map=17/{$lat}/{$lng}";
        } elseif ($kind === 'contact') {
            $contact = User::whereKey($request->contact_id)->where('is_active', true)->where('is_banned', false)->first();
            abort_if(! $contact || $me->isBlockedWith($contact), 422, 'Ce contact ne peut pas être partagé.');
            $meta = ['kind' => 'contact', 'user_id' => $contact->id, 'name' => $contact->full_name, 'username' => $contact->username, 'avatar' => $contact->avatar_url];
            $contenu = '👤 '.$contact->full_name.' : '.url('/'.$contact->username);
        }

        if (! $kind && $request->hasFile('attachments')) {
            $file = $request->file('attachments')[0];
            $attachmentMime = $file->getMimeType();
            if ($request->boolean('view_once') && (str_starts_with($attachmentMime, 'image/') || str_starts_with($attachmentMime, 'video/'))) {
                // Vue unique : le fichier reste privé et n'a aucune adresse publique
                $chemin = $file->store('messages/uniques/'.date('Y/m'), private_disk());
                $meta = ['kind' => 'unique', 'path' => $chemin, 'mime' => $attachmentMime, 'media' => str_starts_with($attachmentMime, 'video/') ? 'video' : 'image'];
                $contenu = null;
            } else {
                $saved = app(\App\Services\ImageProcessor::class)->store($file, 'messages/'.date('Y/m'), 'message');
                $attachment = $saved['path'];
                $attachmentName = $file->getClientOriginalName();
                $attachmentSize = $saved['size'];
            }
        }

        $type = match (true) {
            ($meta['kind'] ?? null) === 'unique' => $meta['media'],
            (bool) $attachment => $this->detectType($attachmentName, $attachmentMime),
            (bool) $sticker => $sticker->kind,
            (bool) $request->gif_url => 'gif',
            default => 'text',
        };
        // Message vocal : le navigateur l'enregistre dans un conteneur webm ou mp4, qui est aussi celui des
        // vidéos. C'est l'application qui sait qu'il n'y a que du son dedans, et elle le déclare ici.
        if ($attachment && $request->input('type') === 'audio' && $request->integer('duration') > 0
            && in_array($attachmentMime, ['audio/webm', 'audio/ogg', 'audio/mp4', 'audio/mpeg', 'video/webm', 'video/mp4'], true)) {
            $type = 'audio';
        }

        // Mentions : seulement des membres actuels du groupe
        if ($conv->type === 'group' && $request->filled('mentions')) {
            $mentions = $conv->activeParticipants()->whereIn('users.id', $request->mentions)->pluck('users.id')->all();
            if ($mentions) $meta['mentions'] = $mentions;
        }

        $message = $conv->messages()->create([
            'sender_id'       => $me->id,
            'reply_to_id'     => $request->reply_to_id,
            'type'            => $type,
            'content'         => $contenu,
            'meta'            => $meta ?: null,
            'client_id'       => $repere,
            'attachment'      => $attachment,
            'attachment_name' => $attachmentName,
            'attachment_size' => $attachmentSize,
            'gif_url'         => $sticker?->kind === 'gif' ? $sticker->url : $request->gif_url,
            'sticker_url'     => $sticker?->kind === 'sticker' ? $sticker->url : null,
            'duration'        => $request->integer('duration') ?: null,
            'sent_at'         => now(),
        ]);

        if ($message->type === 'video' && \App\Jobs\ProcessStoredVideoJob::isVideoPath($message->attachment)) {
            \App\Jobs\ProcessStoredVideoJob::dispatch(\App\Models\Message::class, $message->id)->afterCommit();
        }
        if (! $kind && ApercuDeLien::premierLien($message->content)) {
            ApercuDeLienJob::dispatch($message->id)->afterCommit();
        }

        // Un nouveau message sort la conversation des archives des autres participants.
        DB::table('conversation_participants')->where('conversation_id', $conv->id)->where('user_id', '!=', $me->id)->where('is_archived', true)->update(['is_archived' => false]);
        // Répondre, c'est avoir lu.
        $conv->participants()->updateExistingPivot($me->id, ['last_read_at' => now(), 'marked_unread' => false]);

        $message->load(self::relations());
        broadcast(new MessageSent($message))->toOthers();

        return response()->json($this->presenter(collect([$message]))->first(), 201);
    }

    /** Modifier son message, pendant 15 minutes. */
    public function update(Request $request, Message $message)
    {
        $data = $request->validate(['content' => 'required|string|max:20000']);
        $this->authorizeParticipant($message->conversation_id);
        abort_unless($message->sender_id === Auth::id(), 403, 'Seul l\'auteur peut modifier ce message.');
        abort_if($message->is_deleted_for_all || in_array($message->type, Messagerie::INFOS, true) || isset($message->meta['kind']), 422, 'Ce message ne peut pas être modifié.');
        abort_if($message->created_at->lt(now()->subMinutes(Messagerie::MINUTES_POUR_MODIFIER)), 422, 'Un message se modifie pendant '.Messagerie::MINUTES_POUR_MODIFIER.' minutes après l\'envoi.');

        $meta = $message->meta ?? [];
        unset($meta['preview']);
        $message->update(['content' => app(\App\Services\WordFilterService::class)->apply(trim($data['content'])), 'meta' => $meta ?: null, 'edited_at' => now()]);
        if (ApercuDeLien::premierLien($message->content)) ApercuDeLienJob::dispatch($message->id)->afterCommit();

        $patch = ['content' => $message->content, 'meta' => $message->meta, 'edited_at' => $message->edited_at->toIso8601String()];
        broadcast(new MessageUpdated($message->conversation_id, $message->id, $patch))->toOthers();

        return response()->json($patch);
    }

    /**
     * Supprimer un message.
     *  - « pour moi » : n'importe quel membre de la conversation le retire de SA vue, l'autre le voit toujours ;
     *  - « pour tous » : l'auteur (ou un administrateur du groupe) ; le contenu et la pièce jointe sont effacés.
     */
    public function destroy(Request $request, Message $message)
    {
        $this->authorizeParticipant($message->conversation_id);
        if ($request->boolean('for_all')) {
            $conv = $message->conversation;
            $admin = $conv->type === 'group' && $conv->isAdminOf(Auth::id());
            abort_unless($message->sender_id === Auth::id() || $admin, 403, 'Seul l\'auteur peut supprimer un message pour tout le monde.');
            abort_if(in_array($message->type, Messagerie::INFOS, true), 422, 'Ce message ne peut pas être supprimé pour tout le monde.');
            // Un fichier transféré est partagé par plusieurs messages : il ne disparaît qu'avec le dernier
            if ($message->attachment && ! Message::where('attachment', $message->attachment)->whereKeyNot($message->id)->exists()) {
                Storage::disk(media_disk())->delete($message->attachment);
            }
            if (($message->meta['kind'] ?? null) === 'unique') Storage::disk(private_disk())->delete($message->meta['path']);
            $message->update(['is_deleted_for_all' => true, 'content' => null, 'attachment' => null, 'attachment_name' => null, 'attachment_size' => null, 'gif_url' => null, 'sticker_url' => null, 'meta' => null]);
            PinnedMessage::where('message_id', $message->id)->delete();
            broadcast(new \App\Events\MessageDeleted($message))->toOthers();
        } else {
            $message->deletions()->firstOrCreate(['user_id' => Auth::id()]);
        }
        return response()->json(['deleted' => true]);
    }

    /** Réaction emoji (une par membre) : même emoji = retrait, autre emoji = remplacement. */
    public function react(Request $request, Message $message)
    {
        $request->validate(['emoji' => 'required|string|max:10']);
        $this->authorizeParticipant($message->conversation_id);
        abort_if($message->is_deleted_for_all, 404);

        $existing = $message->reactions()->where('user_id', Auth::id())->first();
        if ($existing) {
            $existing->emoji === $request->emoji ? $existing->delete() : $existing->update(['emoji' => $request->emoji]);
        } else {
            $message->reactions()->create(['user_id' => Auth::id(), 'emoji' => $request->emoji]);
        }

        $reactions = $message->reactions()->get(['user_id', 'emoji'])->toArray();
        broadcast(new MessageReactionChanged($message->conversation_id, $message->id, $reactions))->toOthers();
        return response()->json(['reactions' => $reactions]);
    }

    /**
     * Accusés de lecture : marque comme lus les messages reçus de la conversation.
     * Si le membre a désactivé ses accusés, rien n'est enregistré (réciprocité : il ne voit pas non plus ceux des autres).
     */
    public function markRead(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation->id);
        $me = Auth::user();
        $this->messagerie->distribuer($me->id);
        $conversation->participants()->updateExistingPivot($me->id, ['last_read_at' => now(), 'marked_unread' => false]);

        if ($me->show_read_receipts === false) {
            return response()->json(['marked' => 0]);
        }

        $ids = $this->messagerie->visibles($conversation, $me->id)
            ->where('sender_id', '!=', $me->id)->where('is_deleted_for_all', false)->whereNotIn('type', Messagerie::INFOS)
            ->whereNotIn('messages.id', fn ($q) => $q->select('message_id')->from('message_reads')->where('user_id', $me->id))
            ->pluck('messages.id')->all();

        if ($ids) {
            $now = now();
            DB::table('message_reads')->insertOrIgnore(array_map(fn ($id) => ['message_id' => $id, 'user_id' => $me->id, 'read_at' => $now], $ids));
            broadcast(new MessagesRead($conversation->id, $me->id, $ids, $now->toIso8601String()))->toOthers();
        }
        return response()->json(['marked' => count($ids)]);
    }

    /** « Infos » d'un message qu'on a envoyé : à qui il est arrivé, qui l'a lu, et à quelle heure. */
    public function info(Message $message)
    {
        $this->authorizeParticipant($message->conversation_id);
        abort_unless($message->sender_id === Auth::id(), 403, 'Les informations ne sont visibles que par l\'auteur.');
        $message->load('reads', 'deliveries', 'conversation.participants');
        $lectures = Auth::user()->show_read_receipts === false ? collect() : $message->reads->keyBy('user_id');
        $arrivees = $message->deliveries->keyBy('user_id');

        return response()->json([
            'sent_at'    => ($message->sent_at ?? $message->created_at)->toIso8601String(),
            'edited_at'  => $message->edited_at?->toIso8601String(),
            'recipients' => $message->conversation->participants
                ->filter(fn (User $u) => $u->id !== Auth::id() && ! $u->pivot->left_at)
                ->map(fn (User $u) => [
                    'id' => $u->id, 'name' => $u->full_name, 'avatar_url' => $u->avatar_url,
                    'delivered_at' => ($arrivees[$u->id] ?? null)?->delivered_at?->toIso8601String() ?? ($lectures[$u->id] ?? null)?->read_at?->toIso8601String(),
                    'read_at'      => ($lectures[$u->id] ?? null)?->read_at?->toIso8601String(),
                    'played_at'    => ($arrivees[$u->id] ?? null)?->played_at?->toIso8601String(),
                    'opened_at'    => ($arrivees[$u->id] ?? null)?->opened_at?->toIso8601String(),
                ])->values(),
        ]);
    }

    /** Marquer (ou démarquer) un message comme important : visible par soi seul. */
    public function star(Message $message)
    {
        $this->authorizeParticipant($message->conversation_id);
        abort_if($message->is_deleted_for_all, 404);
        $q = DB::table('message_stars')->where('message_id', $message->id)->where('user_id', Auth::id());
        $marque = ! $q->exists();
        $marque ? DB::table('message_stars')->insert(['message_id' => $message->id, 'user_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]) : $q->delete();

        return response()->json(['starred' => $marque]);
    }

    /** Voter à un sondage (la liste envoyée remplace le vote précédent ; vide : on retire son vote). */
    public function vote(Request $request, Message $message)
    {
        $this->authorizeParticipant($message->conversation_id);
        abort_unless(($message->meta['kind'] ?? null) === 'poll' && ! $message->is_deleted_for_all, 404);
        $choix = $request->validate(['options' => 'present|array|max:12', 'options.*' => 'integer|distinct|min:0|max:'.(count($message->meta['options']) - 1)])['options'];
        abort_if(empty($message->meta['multiple']) && count($choix) > 1, 422, 'Un seul choix est possible.');

        DB::transaction(function () use ($message, $choix) {
            $message->pollVotes()->where('user_id', Auth::id())->delete();
            foreach ($choix as $i) $message->pollVotes()->create(['user_id' => Auth::id(), 'option' => $i]);
        });
        $votes = $message->pollVotes()->get(['user_id', 'option'])->toArray();
        broadcast(new MessageUpdated($message->conversation_id, $message->id, ['poll_votes' => $votes]))->toOthers();

        return response()->json(['poll_votes' => $votes]);
    }

    /** Un message vocal a été écouté : le micro passe au bleu chez l'expéditeur. */
    public function played(Message $message)
    {
        $this->authorizeParticipant($message->conversation_id);
        abort_unless($message->type === 'audio' && $message->sender_id !== Auth::id(), 422);
        $d = MessageDelivery::firstOrCreate(['message_id' => $message->id, 'user_id' => Auth::id()], ['delivered_at' => now()]);
        if (! $d->played_at) {
            $d->update(['played_at' => now()]);
            broadcast(new MessageUpdated($message->conversation_id, $message->id, ['played_by' => Auth::id()]))->toOthers();
        }

        return response()->json(['played' => true]);
    }

    /** Photo ou vidéo à vue unique : chaque destinataire l'ouvre une fois, puis le fichier disparaît. */
    public function viewOnce(Message $message)
    {
        $this->authorizeParticipant($message->conversation_id);
        $meta = $message->meta ?? [];
        abort_unless(($meta['kind'] ?? null) === 'unique' && ! $message->is_deleted_for_all, 404);
        abort_if($message->sender_id === Auth::id(), 403, 'Vous ne pouvez pas rouvrir une vue unique que vous avez envoyée.');
        $disque = Storage::disk(private_disk());

        $ouvrir = DB::transaction(function () use ($message) {
            MessageDelivery::firstOrCreate(['message_id' => $message->id, 'user_id' => Auth::id()], ['delivered_at' => now()]);

            return MessageDelivery::where('message_id', $message->id)->where('user_id', Auth::id())->whereNull('opened_at')->update(['opened_at' => now()]);
        });
        abort_if(! $ouvrir || ! $disque->exists($meta['path']), 410, 'Cette vue unique a déjà été ouverte.');
        rescue(fn () => broadcast(new MessageUpdated($message->conversation_id, $message->id, ['opened_by' => Auth::id()]))->toOthers(), report: false);

        $contenu = $disque->get($meta['path']);
        $restants = $message->conversation->activeParticipants()->where('users.id', '!=', $message->sender_id)->pluck('users.id')
            ->diff(MessageDelivery::where('message_id', $message->id)->whereNotNull('opened_at')->pluck('user_id'));
        if ($restants->isEmpty()) $disque->delete($meta['path']);

        return response($contenu, 200, ['Content-Type' => $meta['mime'], 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function authorizeParticipant(int $conversationId): void
    {
        abort_unless(Conversation::find($conversationId)?->hasActiveMember(Auth::id()), 403);
    }

    /** Épingler : tout participant dans une discussion privée, administrateur seulement dans un groupe. */
    public function pin(Message $message)
    {
        $conv = $message->conversation;
        abort_unless($conv->hasActiveMember(Auth::id()), 403);
        abort_if($conv->type === 'group' && ! $conv->isAdminOf(Auth::id()), 403, 'Seuls les administrateurs du groupe peuvent épingler un message.');
        abort_if($message->is_deleted_for_all, 404);
        abort_if(PinnedMessage::where('conversation_id', $conv->id)->count() >= 5
            && ! PinnedMessage::where('conversation_id', $conv->id)->where('message_id', $message->id)->exists(), 422, 'Cinq messages épinglés au maximum : désépinglez-en un d\'abord.');
        $p = PinnedMessage::firstOrCreate(['conversation_id' => $conv->id, 'message_id' => $message->id], ['pinned_by' => Auth::id()]);
        if ($p->wasRecentlyCreated) $this->messagerie->information($conv, Auth::id(), Auth::user()->first_name.' a épinglé un message', ['message_id' => $message->id]);
        return response()->json(['pinned' => true]);
    }

    public function unpin(Message $message)
    {
        $conv = $message->conversation;
        abort_unless($conv->hasActiveMember(Auth::id()), 403);
        abort_if($conv->type === 'group' && ! $conv->isAdminOf(Auth::id()), 403, 'Seuls les administrateurs du groupe peuvent désépingler un message.');
        PinnedMessage::where('conversation_id', $conv->id)->where('message_id', $message->id)->delete();
        return response()->json(['pinned' => false]);
    }

    private function detectType(string $name, ?string $mime = null): string
    {
        // Le type MIME fait foi : un message vocal arrive en .webm, qui est aussi une extension vidéo.
        if ($mime) {
            if (str_starts_with($mime, 'audio/')) return 'audio';
            if (str_starts_with($mime, 'video/')) return 'video';
            if (str_starts_with($mime, 'image/')) return 'image';
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return match(true) {
            in_array($ext, ['jpg','jpeg','png','gif','webp']) => 'image',
            in_array($ext, ['mp4','mov','avi','webm'])        => 'video',
            in_array($ext, ['mp3','ogg','wav','m4a'])         => 'audio',
            default                                            => 'file',
        };
    }

    public function forward(Request $request, Message $message)
    {
        $request->validate(['conversation_ids' => 'required|array|max:5', 'conversation_ids.*' => 'exists:conversations,id']);
        $me = Auth::user();
        $this->authorizeParticipant($message->conversation_id);
        abort_if($message->is_deleted_for_all, 404);
        abort_if(! $this->messagerie->filtrer(Message::query()->whereKey($message->id), $me->id)->exists(), 404);
        abort_if(in_array($message->type, Messagerie::INFOS, true) || ($message->meta['kind'] ?? null) === 'unique', 422, 'Ce message ne peut pas être transféré.');
        $meta = $message->meta ?? [];
        unset($meta['mentions']);
        foreach (array_unique($request->conversation_ids) as $convId) {
            $conv = Conversation::find($convId);
            if (!$conv || !$conv->hasActiveMember($me->id)) continue;
            if ($conv->type === 'private') {
                $other = $conv->participants()->where('users.id', '!=', $me->id)->first();
                if ($other && $me->isBlockedWith($other)) continue;
            }
            if ($conv->type === 'group' && $conv->admins_only && ! $conv->isAdminOf($me->id)) continue;
            $fwd = $conv->messages()->create([
                'sender_id'           => $me->id,
                'type'                => $message->type,
                'content'             => $message->content,
                'meta'                => $meta ?: null,
                'attachment'          => $message->attachment,
                'attachment_name'     => $message->attachment_name,
                'attachment_size'     => $message->attachment_size,
                'duration'            => $message->duration,
                'gif_url'             => $message->gif_url,
                'sticker_url'         => $message->sticker_url,
                'forwarded_from_id'   => $message->id,
                'sent_at'             => now(),
            ]);
            broadcast(new \App\Events\MessageSent($fwd->load(self::relations())))->toOthers();
        }
        return response()->json(['forwarded' => true]);
    }
}
