<?php
namespace App\Http\Controllers;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ConversationController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $conversations = $user->conversations()
            ->with('participants')
            ->wherePivot('is_archived', false)
            ->orderByDesc(function ($q) {
                $q->select('created_at')->from('messages')->whereColumn('conversation_id','conversations.id')->latest()->limit(1);
            })
            ->get();
        // Dernier message VISIBLE par ce membre : un message qu'il a supprimé « pour moi » ne doit plus apparaître dans l'aperçu
        $last = \App\Models\Message::query()
            ->whereIn('conversation_id', $conversations->pluck('id'))
            ->whereRaw('messages.id = (select max(m2.id) from messages m2 where m2.conversation_id = messages.conversation_id and m2.is_deleted_for_all = false and not exists (select 1 from message_deletions d where d.message_id = m2.id and d.user_id = ?))', [$user->id])
            ->get()->keyBy('conversation_id');
        // Messages non lus de toutes les conversations en UNE requête (et non une par conversation).
        $unread = \App\Models\Message::query()
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', $user->id))
            ->whereIn('messages.conversation_id', $conversations->pluck('id'))
            ->where('messages.sender_id', '!=', $user->id)
            ->where('messages.is_deleted_for_all', false)
            ->where(fn ($q) => $q->whereNull('cp.last_read_at')->orWhereColumn('messages.created_at', '>', 'cp.last_read_at'))
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, count(*) as n')
            ->get()->pluck('n', 'conversation_id');
        $conversations = $conversations->map(fn ($c) => $this->formatConversation($c, $user, $last->get($c->id), (int) ($unread[$c->id] ?? 0)));
        return view('messages.index', compact('conversations'));
    }

    public function show(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $conversation->participants()->updateExistingPivot(Auth::id(), ['last_read_at' => now()]);
        return view('messages.show', ['conversation' => $conversation->load('participants')]);
    }

    public function createPrivate(Request $request)
    {
        $request->validate(['user_id' => 'required|exists:users,id']);
        $me     = Auth::user();
        $other  = User::findOrFail($request->user_id);
        abort_if($other->id === $me->id, 422, 'Vous ne pouvez pas vous écrire à vous-même.');
        abort_if($me->isBlockedWith($other), 403, 'Vous ne pouvez pas écrire à ce membre.');
        // Check existing
        $existing = $me->conversations()
            ->where('type','private')
            ->whereHas('participants', fn($q) => $q->where('user_id', $other->id))
            ->first();
        if ($existing) return response()->json(['conversation_id' => $existing->id]);
        $conv = Conversation::create(['type'=>'private','created_by'=>$me->id]);
        $conv->participants()->attach([$me->id, $other->id]);
        return response()->json(['conversation_id' => $conv->id], 201);
    }

    public function createGroup(Request $request)
    {
        $request->validate([
            'name'        => 'required|string|max:100',
            'member_ids'  => 'required|array|min:1|max:249',
            'member_ids.*'=> 'exists:users,id',
        ]);
        $me   = Auth::user();
        $conv = Conversation::create(['type'=>'group','name'=>$request->name,'created_by'=>$me->id,'link_token'=>Str::random(24)]);
        $members = array_merge([$me->id], $request->member_ids);
        $attachData = collect($members)->mapWithKeys(fn($id) => [$id => ['role' => $id === $me->id ? 'admin' : 'member']])->toArray();
        $conv->participants()->attach($attachData);
        return response()->json(['conversation_id' => $conv->id], 201);
    }

    public function archive(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $conversation->participants()->updateExistingPivot(Auth::id(), ['is_archived' => true]);
        return response()->json(['archived' => true]);
    }

    public function mute(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $current = $conversation->participants()->where('user_id', Auth::id())->value('is_muted');
        $conversation->participants()->updateExistingPivot(Auth::id(), ['is_muted' => !$current]);
        return response()->json(['muted' => !$current]);
    }

    public function leave(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $conversation->participants()->updateExistingPivot(Auth::id(), ['left_at' => now()]);
        return response()->json(['left' => true]);
    }

    private function authorizeParticipant(Conversation $conversation): void
    {
        abort_unless($conversation->participants()->where('user_id', Auth::id())->exists(), 403);
    }

    private function formatConversation(Conversation $conv, User $user, ?\App\Models\Message $last = null, ?int $unread = null): array
    {
        $other = $conv->type === 'private'
            ? $conv->participants->firstWhere('id', '!=', $user->id)
            : null;
        return [
            'id'            => $conv->id,
            'type'          => $conv->type,
            'name'          => $conv->type === 'private' ? $other?->full_name : $conv->name,
            'avatar'        => $conv->type === 'private' ? $other?->avatar_url : $conv->avatar_url,
            'is_online'     => $other?->is_online,
            'last_message'  => $last ? ($last->content ?: ($last->attachment ? '📎 Pièce jointe' : ($last->gif_url ? 'GIF' : null))) : null,
            'last_at'       => $last?->created_at,
            'unread_count'  => $unread ?? $conv->unreadCountFor($user->id),
            'is_muted'      => (bool) $conv->pivot->is_muted,
        ];
    }
}
