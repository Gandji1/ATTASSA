<?php
namespace App\Http\Controllers;
use App\Models\Conversation;
use App\Models\Message;
use App\Events\MessageSent;
use App\Events\MessagesRead;
use App\Events\MessageReactionChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

    public function index(Conversation $conversation, Request $request)
    {
        abort_unless($conversation->hasActiveMember(Auth::id()), 403);
        $messages = $conversation->messages()
            ->whereDoesntHave('deletions', fn($q) => $q->where('user_id', Auth::id()))
            ->where('is_deleted_for_all', false)
            ->with('sender','reactions:id,message_id,user_id,emoji','reads:id,message_id,user_id,read_at','replyTo.sender')
            ->latest()
            ->paginate(30);
        // Réciprocité : qui a désactivé ses accusés de lecture ne voit pas ceux des autres.
        if (Auth::user()->show_read_receipts === false) {
            $messages->getCollection()->each->setRelation('reads', collect());
        }
        return response()->json($messages);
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
            'type'            => 'in:text,image,video,audio,file,gif',
            'duration'        => 'nullable|integer|min:1|max:600',   // message vocal : durée en secondes
        ]);

        $conv = Conversation::findOrFail($request->conversation_id);
        abort_unless($conv->hasActiveMember(Auth::id()), 403);
        // Dans une conversation privée, un blocage (dans un sens ou l'autre) coupe l'envoi
        if ($conv->type === 'private') {
            $other = $conv->participants()->where('users.id', '!=', Auth::id())->first();
            abort_if($other && Auth::user()->isBlockedWith($other), 403, 'Vous ne pouvez plus échanger avec ce membre.');
        }

        $attachment = null;
        $attachmentName = null;
        $attachmentSize = null;
        $attachmentMime = null;
        if ($request->hasFile('attachments')) {
            $file = $request->file('attachments')[0];
            $attachmentMime = $file->getMimeType();
            $saved = app(\App\Services\ImageProcessor::class)->store($file, 'messages/'.date('Y/m'), 'message');
            $attachment = $saved['path'];
            $attachmentName = $file->getClientOriginalName();
            $attachmentSize = $saved['size'];
        }

        $type = $attachment ? $this->detectType($attachmentName, $attachmentMime) : ($request->gif_url ? 'gif' : 'text');
        // Message vocal : le navigateur l'enregistre dans un conteneur webm ou mp4, qui est aussi celui des
        // vidéos. C'est l'application qui sait qu'il n'y a que du son dedans, et elle le déclare ici.
        if ($attachment && $request->input('type') === 'audio' && $request->integer('duration') > 0
            && in_array($attachmentMime, ['audio/webm', 'audio/ogg', 'audio/mp4', 'audio/mpeg', 'video/webm', 'video/mp4'], true)) {
            $type = 'audio';
        }

        $message = $conv->messages()->create([
            'sender_id'       => Auth::id(),
            'reply_to_id'     => $request->reply_to_id,
            'type'            => $type,
            'content'         => app(\App\Services\WordFilterService::class)->apply($request->content),
            'attachment'      => $attachment,
            'attachment_name' => $attachmentName,
            'attachment_size' => $attachmentSize,
            'gif_url'         => $request->gif_url,
            'duration'        => $request->integer('duration') ?: null,
            'sent_at'         => now(),
        ]);

        if ($message->type === 'video' && \App\Jobs\ProcessStoredVideoJob::isVideoPath($message->attachment)) {
            \App\Jobs\ProcessStoredVideoJob::dispatch(\App\Models\Message::class, $message->id)->afterCommit();
        }

        // Un nouveau message sort la conversation des archives des autres participants.
        \DB::table('conversation_participants')->where('conversation_id', $conv->id)->where('user_id', '!=', Auth::id())->where('is_archived', true)->update(['is_archived' => false]);

        $message->load('sender','replyTo.sender','reactions','reads');
        broadcast(new MessageSent($message))->toOthers();

        return response()->json($message, 201);
    }

    /**
     * Supprimer un message.
     *  - « pour moi » : n'importe quel membre de la conversation le retire de SA vue, l'autre le voit toujours ;
     *  - « pour tous » : seul l'auteur ; le contenu et la pièce jointe sont effacés.
     */
    public function destroy(Request $request, Message $message)
    {
        $this->authorizeParticipant($message->conversation_id);
        if ($request->boolean('for_all')) {
            abort_unless($message->sender_id === Auth::id(), 403, 'Seul l\'auteur peut supprimer un message pour tout le monde.');
            if ($message->attachment) {
                \Illuminate\Support\Facades\Storage::disk(media_disk())->delete($message->attachment);
            }
            $message->update(['is_deleted_for_all' => true, 'content' => null, 'attachment' => null, 'attachment_name' => null, 'attachment_size' => null, 'gif_url' => null]);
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
        $conversation->participants()->updateExistingPivot($me->id, ['last_read_at' => now()]);

        if ($me->show_read_receipts === false) {
            return response()->json(['marked' => 0]);
        }

        $ids = $conversation->messages()
            ->where('sender_id', '!=', $me->id)->where('is_deleted_for_all', false)
            ->whereNotIn('id', fn ($q) => $q->select('message_id')->from('message_reads')->where('user_id', $me->id))
            ->pluck('id')->all();

        if ($ids) {
            $now = now();
            DB::table('message_reads')->insertOrIgnore(array_map(fn ($id) => ['message_id' => $id, 'user_id' => $me->id, 'read_at' => $now], $ids));
            broadcast(new MessagesRead($conversation->id, $me->id, $ids, $now->toIso8601String()))->toOthers();
        }
        return response()->json(['marked' => count($ids)]);
    }

    private function authorizeParticipant(int $conversationId): void
    {
        abort_unless(\App\Models\Conversation::whereKey($conversationId)->forUser(Auth::id())->exists(), 403);
    }

    /** Épingler : tout participant dans une discussion privée, administrateur seulement dans un groupe. */
    public function pin(Message $message)
    {
        $conv = $message->conversation;
        abort_unless($conv->hasActiveMember(Auth::id()), 403);
        abort_if($conv->type === 'group' && ! $conv->isAdminOf(Auth::id()), 403, 'Seuls les administrateurs du groupe peuvent épingler un message.');
        abort_if($message->is_deleted_for_all, 404);
        abort_if(\App\Models\PinnedMessage::where('conversation_id', $conv->id)->count() >= 5
            && ! \App\Models\PinnedMessage::where('conversation_id', $conv->id)->where('message_id', $message->id)->exists(), 422, 'Cinq messages épinglés au maximum : désépinglez-en un d\'abord.');
        \App\Models\PinnedMessage::firstOrCreate(['conversation_id' => $conv->id, 'message_id' => $message->id], ['pinned_by' => Auth::id()]);
        return response()->json(['pinned' => true]);
    }

    public function unpin(Message $message)
    {
        $conv = $message->conversation;
        abort_unless($conv->hasActiveMember(Auth::id()), 403);
        abort_if($conv->type === 'group' && ! $conv->isAdminOf(Auth::id()), 403, 'Seuls les administrateurs du groupe peuvent désépingler un message.');
        \App\Models\PinnedMessage::where('conversation_id', $conv->id)->where('message_id', $message->id)->delete();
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
        foreach (array_unique($request->conversation_ids) as $convId) {
            $conv = \App\Models\Conversation::find($convId);
            if (!$conv || !$conv->hasActiveMember($me->id)) continue;
            if ($conv->type === 'private') {
                $other = $conv->participants()->where('users.id', '!=', $me->id)->first();
                if ($other && $me->isBlockedWith($other)) continue;
            }
            $fwd = $conv->messages()->create([
                'sender_id'           => $me->id,
                'type'                => $message->type,
                'content'             => $message->content,
                'attachment'          => $message->attachment,
                'attachment_name'     => $message->attachment_name,
                'attachment_size'     => $message->attachment_size,
                'gif_url'             => $message->gif_url,
                'forwarded_from_id'   => $message->id,
                'sent_at'             => now(),
            ]);
            broadcast(new \App\Events\MessageSent($fwd))->toOthers();
        }
        return response()->json(['forwarded' => true]);
    }
}
