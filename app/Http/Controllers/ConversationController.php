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
            ->with('lastMessage.sender', 'participants')
            ->wherePivot('is_archived', false)
            ->orderByDesc(function ($q) {
                $q->select('created_at')->from('messages')->whereColumn('conversation_id','conversations.id')->latest()->limit(1);
            })
            ->get()
            ->map(fn($c) => $this->formatConversation($c, $user));
        return view('messages.index', compact('conversations'));
    }

    public function show(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $conversation->participants()->where('user_id', Auth::id())->update(['last_read_at' => now()]);
        return view('messages.show', ['conversation' => $conversation->load('participants')]);
    }

    public function createPrivate(Request $request)
    {
        $request->validate(['user_id' => 'required|exists:users,id']);
        $me     = Auth::user();
        $other  = User::findOrFail($request->user_id);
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
        $conversation->participants()->where('user_id', Auth::id())->update(['is_archived' => true]);
        return response()->json(['archived' => true]);
    }

    public function mute(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $current = $conversation->participants()->where('user_id', Auth::id())->value('is_muted');
        $conversation->participants()->where('user_id', Auth::id())->update(['is_muted' => !$current]);
        return response()->json(['muted' => !$current]);
    }

    public function leave(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $conversation->participants()->where('user_id', Auth::id())->update(['left_at' => now()]);
        return response()->json(['left' => true]);
    }

    private function authorizeParticipant(Conversation $conversation): void
    {
        abort_unless($conversation->participants()->where('user_id', Auth::id())->exists(), 403);
    }

    private function formatConversation(Conversation $conv, User $user): array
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
            'last_message'  => $conv->lastMessage?->content,
            'last_at'       => $conv->lastMessage?->created_at,
            'unread_count'  => $conv->unreadCountFor($user->id),
            'is_muted'      => (bool) $conv->pivot->is_muted,
        ];
    }
}
// NOTE: méthode destroy à ajouter
