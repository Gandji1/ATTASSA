<?php
namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConversationController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $archived = $request->boolean('archived');
        $conversations = $user->conversations()
            ->with('participants', 'listing.images')
            ->wherePivot('is_archived', $archived)
            ->orderByDesc(function ($q) {
                $q->select('created_at')->from('messages')->whereColumn('conversation_id','conversations.id')->latest()->limit(1);
            })
            ->get();
        // Dernier message VISIBLE par ce membre : un message qu'il a supprimé « pour moi » ne doit plus apparaître dans l'aperçu
        $last = Message::query()
            ->whereIn('conversation_id', $conversations->pluck('id'))
            ->whereRaw('messages.id = (select max(m2.id) from messages m2 where m2.conversation_id = messages.conversation_id and m2.is_deleted_for_all = false and not exists (select 1 from message_deletions d where d.message_id = m2.id and d.user_id = ?))', [$user->id])
            ->get()->keyBy('conversation_id');
        // Messages non lus de toutes les conversations en UNE requête (et non une par conversation).
        $unread = Message::query()
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', $user->id))
            ->whereIn('messages.conversation_id', $conversations->pluck('id'))
            ->where('messages.sender_id', '!=', $user->id)
            ->where('messages.is_deleted_for_all', false)
            ->where(fn ($q) => $q->whereNull('cp.last_read_at')->orWhereColumn('messages.created_at', '>', 'cp.last_read_at'))
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, count(*) as n')
            ->get()->pluck('n', 'conversation_id');
        $conversations = $conversations->map(fn ($c) => $this->formatConversation($c, $user, $last->get($c->id), (int) ($unread[$c->id] ?? 0)));
        $archivedCount = $archived ? null : $user->conversations()->wherePivot('is_archived', true)->count();
        return view('messages.index', compact('conversations', 'archived', 'archivedCount'));
    }

    /** Nombre total de messages non lus (conversations en sourdine exclues) : pastille de la messagerie. */
    public function unreadCount()
    {
        $n = Message::query()
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', Auth::id()))
            ->whereNull('cp.left_at')->where('cp.is_muted', false)
            ->where('messages.sender_id', '!=', Auth::id())
            ->where('messages.is_deleted_for_all', false)
            ->where(fn ($q) => $q->whereNull('cp.last_read_at')->orWhereColumn('messages.created_at', '>', 'cp.last_read_at'))
            ->count();
        return response()->json(['count' => min($n, 99)]);
    }

    public function show(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $conversation->participants()->updateExistingPivot(Auth::id(), ['last_read_at' => now()]);
        return view('messages.show', ['conversation' => $conversation->load('participants', 'listing.images')]);
    }

    /** Membres que l'on peut inviter dans une conversation : amis d'abord, ou résultat de recherche. Jamais soi-même, les comptes bloqués ni les comptes suspendus. */
    public function contacts(Request $request)
    {
        $me = Auth::user();
        $q  = $request->string('q')->trim()->toString();
        $query = $q !== ''
            ? User::query()->searchableBy($me, $q)
            : $me->friends()->where('users.is_active', true)->where('users.is_banned', false)
                ->whereNotIn('users.id', fn ($b) => $b->select('blocked_id')->from('user_blocks')->where('blocker_id', $me->id))
                ->whereNotIn('users.id', fn ($b) => $b->select('blocker_id')->from('user_blocks')->where('blocked_id', $me->id));
        $excluded = $request->input('exclude', []);
        $users = $query->where('users.id', '!=', $me->id)
            ->when(is_array($excluded) && $excluded, fn ($w) => $w->whereNotIn('users.id', array_map('intval', $excluded)))
            ->orderBy('users.first_name')->limit(30)
            ->get(['users.id', 'users.first_name', 'users.last_name', 'users.username', 'users.avatar', 'users.last_seen_at', 'users.show_online_status']);
        $friendIds = $me->friends()->whereIn('users.id', $users->pluck('id'))->pluck('users.id')->flip();
        return response()->json($users->map(fn ($u) => [
            'id' => $u->id, 'name' => $u->full_name, 'username' => $u->username, 'avatar_url' => $u->avatar_url, 'is_friend' => $friendIds->has($u->id),
        ])->values());
    }

    /** Recherche dans le texte des messages auxquels le membre a accès (conversations actives, hors messages supprimés). */
    public function search(Request $request)
    {
        $request->validate(['q' => 'required|string|min:2|max:100']);
        $me   = Auth::user();
        $like = '%'.addcslashes($request->string('q')->trim()->toString(), '%_\\').'%';
        $rows = Message::query()
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', $me->id)->whereNull('cp.left_at'))
            ->where('messages.is_deleted_for_all', false)
            ->whereNotExists(fn ($d) => $d->selectRaw('1')->from('message_deletions as md')->whereColumn('md.message_id', 'messages.id')->where('md.user_id', $me->id))
            ->whereLike('messages.content', $like)
            ->orderByDesc('messages.id')->limit(20)
            ->get(['messages.id', 'messages.conversation_id', 'messages.sender_id', 'messages.content', 'messages.created_at']);
        $convs = Conversation::with('participants')->whereIn('id', $rows->pluck('conversation_id')->unique())->get()->keyBy('id');
        return response()->json($rows->map(function ($m) use ($convs, $me) {
            $c = $convs[$m->conversation_id];
            $other = $c->type === 'private' ? $c->participants->firstWhere('id', '!=', $me->id) : null;
            return ['message_id' => $m->id, 'conversation_id' => $c->id, 'name' => $other?->full_name ?? $c->name,
                    'snippet' => Str::limit($m->content, 90), 'created_at' => $m->created_at];
        })->values());
    }

    public function createPrivate(Request $request)
    {
        $request->validate(['user_id' => 'required|exists:users,id']);
        $me     = Auth::user();
        $other  = User::findOrFail($request->user_id);
        abort_if($other->id === $me->id, 422, 'Vous ne pouvez pas vous écrire à vous-même.');
        abort_if($me->isBlockedWith($other), 403, 'Vous ne pouvez pas écrire à ce membre.');
        abort_if(! $other->is_active || $other->is_banned, 422, 'Ce compte n\'est pas disponible.');
        // Conversation privée existante ? (une seule par paire de membres)
        $existing = Conversation::where('type', 'private')->whereNull('listing_id')
            ->whereHas('participants', fn ($q) => $q->where('users.id', $me->id))
            ->whereHas('participants', fn ($q) => $q->where('users.id', $other->id))->first();
        if ($existing) {
            // Un message rouvre la conversation si ce membre l'avait archivée.
            $existing->participants()->updateExistingPivot($me->id, ['is_archived' => false]);
            return response()->json(['conversation_id' => $existing->id]);
        }
        $conv = Conversation::create(['type'=>'private','created_by'=>$me->id]);
        $conv->participants()->attach([$me->id, $other->id]);
        return response()->json(['conversation_id' => $conv->id], 201);
    }

    public function createGroup(Request $request)
    {
        $data = $request->validate([
            'name'         => 'required|string|min:1|max:100',
            'member_ids'   => 'required|array|min:1|max:'.(Conversation::MAX_MEMBERS - 1),
            'member_ids.*' => 'integer|distinct|exists:users,id',
        ]);
        $me  = Auth::user();
        $ids = collect($data['member_ids'])->map(fn ($i) => (int) $i)->reject(fn ($i) => $i === $me->id)->unique()->values();
        abort_if($ids->isEmpty(), 422, 'Choisissez au moins un autre membre.');
        $this->assertInvitable($me, $ids->all());

        $conv = DB::transaction(function () use ($data, $me, $ids) {
            $conv = Conversation::create(['type'=>'group','name'=>trim($data['name']),'created_by'=>$me->id,'link_token'=>Str::random(32)]);
            $rows = $ids->mapWithKeys(fn ($id) => [$id => ['role' => 'member']])->all() + [$me->id => ['role' => 'admin']];
            $conv->participants()->attach($rows);
            return $conv;
        });
        return response()->json(['conversation_id' => $conv->id], 201);
    }

    /** Infos de la conversation (membres, rôles, épingles, lien d'invitation pour les administrateurs). */
    public function info(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $me = Auth::id();
        $members = $conversation->activeParticipants()->get();
        $mine = $members->firstWhere('id', $me);
        $pinned = \App\Models\PinnedMessage::with('message:id,content,type,attachment_name')->where('conversation_id', $conversation->id)->latest()->get()
            ->filter(fn ($p) => $p->message && ! $p->message->is_deleted_for_all)
            ->map(fn ($p) => ['message_id' => $p->message_id, 'text' => Str::limit($p->message->content ?: ($p->message->attachment_name ?: 'Pièce jointe'), 80)])->values();
        $isAdmin = $mine?->pivot->role === 'admin';
        return response()->json([
            'id' => $conversation->id, 'type' => $conversation->type, 'name' => $conversation->name, 'description' => $conversation->description,
            'avatar_url' => $conversation->avatar_url, 'created_by' => $conversation->created_by,
            'my_role' => $mine?->pivot->role, 'is_muted' => (bool) $mine?->pivot->is_muted, 'is_archived' => (bool) $mine?->pivot->is_archived,
            'invite_url' => ($conversation->type === 'group' && $isAdmin && $conversation->link_token) ? route('conversations.join.show', $conversation->link_token) : null,
            'members' => $members->map(fn ($u) => ['id' => $u->id, 'name' => $u->full_name, 'username' => $u->username, 'avatar_url' => $u->avatar_url,
                'role' => $u->pivot->role, 'is_me' => $u->id === $me])->values(),
            'pinned' => $pinned,
        ]);
    }

    /** Nom, description et photo du groupe : administrateurs uniquement. */
    public function update(Request $request, Conversation $conversation)
    {
        $this->requireGroupAdmin($conversation);
        $data = $request->validate([
            'name'        => 'sometimes|required|string|min:1|max:100',
            'description' => 'nullable|string|max:500',
            'avatar'      => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        if ($request->hasFile('avatar')) {
            $data['avatar'] = app(\App\Services\ImageProcessor::class)->storePath($request->file('avatar'), 'conversations/avatars', 'avatar');
        } else {
            unset($data['avatar']);
        }
        $conversation->update(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data));
        return response()->json(['name' => $conversation->name, 'description' => $conversation->description, 'avatar_url' => $conversation->avatar_url]);
    }

    /** Ajouter des membres (ou faire revenir ceux qui avaient quitté) : administrateurs uniquement. */
    public function addMembers(Request $request, Conversation $conversation)
    {
        $this->requireGroupAdmin($conversation);
        $data = $request->validate(['member_ids' => 'required|array|min:1|max:50', 'member_ids.*' => 'integer|distinct|exists:users,id']);
        $ids = collect($data['member_ids'])->map(fn ($i) => (int) $i)->unique()->values();
        $this->assertInvitable(Auth::user(), $ids->all());

        $actifs = $conversation->activeParticipants()->pluck('users.id');
        $nouveaux = $ids->diff($actifs)->values();
        abort_if($actifs->count() + $nouveaux->count() > Conversation::MAX_MEMBERS, 422, 'Un groupe est limité à '.Conversation::MAX_MEMBERS.' membres.');
        foreach ($nouveaux as $id) {
            $this->join($conversation, $id);
        }
        return response()->json(['added' => $nouveaux->count()]);
    }

    /** Retirer un membre : un administrateur retire les membres ; seul le créateur retire un autre administrateur. */
    public function removeMember(Conversation $conversation, User $user)
    {
        $this->requireGroupAdmin($conversation);
        abort_if($user->id === Auth::id(), 422, 'Pour partir, utilisez « Quitter le groupe ».');
        $cible = $conversation->activeParticipants()->where('users.id', $user->id)->first();
        abort_unless($cible, 404);
        abort_if($cible->pivot->role === 'admin' && $conversation->created_by !== Auth::id(), 403, 'Seul le créateur du groupe peut retirer un administrateur.');
        $conversation->participants()->updateExistingPivot($user->id, ['left_at' => now()]);
        return response()->json(['removed' => true]);
    }

    /** Promouvoir ou rétrograder un membre. Le créateur ne peut pas être rétrogradé par un autre administrateur. */
    public function setRole(Request $request, Conversation $conversation, User $user)
    {
        $this->requireGroupAdmin($conversation);
        $role = $request->validate(['role' => 'required|in:admin,member'])['role'];
        $cible = $conversation->activeParticipants()->where('users.id', $user->id)->first();
        abort_unless($cible, 404);
        abort_if($role === 'member' && $user->id === $conversation->created_by && Auth::id() !== $conversation->created_by, 403, 'Le créateur du groupe ne peut être rétrogradé que par lui-même.');
        if ($role === 'member') {
            abort_if($conversation->activeParticipants()->wherePivot('role', 'admin')->count() <= 1 && $cible->pivot->role === 'admin', 422, 'Un groupe doit garder au moins un administrateur.');
        }
        $conversation->participants()->updateExistingPivot($user->id, ['role' => $role]);
        return response()->json(['role' => $role]);
    }

    /** Régénère le lien d'invitation : l'ancien lien cesse de fonctionner. */
    public function resetLink(Conversation $conversation)
    {
        $this->requireGroupAdmin($conversation);
        $conversation->update(['link_token' => Str::random(32)]);
        return response()->json(['invite_url' => route('conversations.join.show', $conversation->link_token)]);
    }

    public function joinShow(string $token)
    {
        $conv = $this->conversationByToken($token);
        return view('messages.join', [
            'conversation' => $conv, 'token' => $token,
            'count' => $conv->activeParticipants()->count(), 'already' => $conv->hasActiveMember(Auth::id()),
        ]);
    }

    public function joinByLink(string $token)
    {
        $conv = $this->conversationByToken($token);
        if (! $conv->hasActiveMember(Auth::id())) {
            abort_if($conv->activeParticipants()->count() >= Conversation::MAX_MEMBERS, 422, 'Ce groupe est complet.');
            // Un administrateur du groupe bloqué par le membre, ou l'inverse, interdit l'adhésion par lien.
            $admins = $conv->activeParticipants()->wherePivot('role', 'admin')->get();
            abort_if($admins->isNotEmpty() && $admins->every(fn ($a) => Auth::user()->isBlockedWith($a)), 403, 'Vous ne pouvez pas rejoindre ce groupe.');
            $this->join($conv, Auth::id());
        }
        return response()->json(['conversation_id' => $conv->id, 'url' => route('messages.show', $conv)]);
    }

    public function archive(Request $request, Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $archived = $request->has('archived') ? $request->boolean('archived') : true;
        $conversation->participants()->updateExistingPivot(Auth::id(), ['is_archived' => $archived]);
        return response()->json(['archived' => $archived]);
    }

    public function mute(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $current = $conversation->participants()->where('user_id', Auth::id())->value('is_muted');
        $conversation->participants()->updateExistingPivot(Auth::id(), ['is_muted' => !$current]);
        return response()->json(['muted' => !$current]);
    }

    /**
     * Quitter un groupe. Si le dernier administrateur part, le membre le plus ancien est promu ;
     * si plus personne ne reste, la conversation est fermée. Une discussion privée s'archive, elle ne se quitte pas.
     */
    public function leave(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        abort_unless($conversation->type === 'group', 422, 'Une discussion privée ne se quitte pas : archivez-la.');

        DB::transaction(function () use ($conversation) {
            $conversation->participants()->updateExistingPivot(Auth::id(), ['left_at' => now(), 'role' => 'member']);
            $restants = $conversation->activeParticipants()->orderBy('conversation_participants.joined_at')->orderBy('conversation_participants.id')->get();
            if ($restants->isEmpty()) {
                $conversation->update(['is_active' => false, 'link_token' => null]);
            } elseif ($restants->where('pivot.role', 'admin')->isEmpty()) {
                $conversation->participants()->updateExistingPivot($restants->first()->id, ['role' => 'admin']);
            }
        });
        return response()->json(['left' => true]);
    }

    // ─── Aides ────────────────────────────────────────────────────────────────

    private function authorizeParticipant(Conversation $conversation): void
    {
        abort_unless($conversation->hasActiveMember(Auth::id()), 403);
    }

    private function requireGroupAdmin(Conversation $conversation): void
    {
        abort_unless($conversation->type === 'group', 422, 'Cette action ne concerne que les groupes.');
        abort_unless($conversation->isAdminOf(Auth::id()), 403, 'Réservé aux administrateurs du groupe.');
    }

    /** Refuse l'invitation de comptes inactifs, suspendus ou en blocage avec l'invitant. */
    private function assertInvitable(User $me, array $ids): void
    {
        $users = User::whereIn('id', $ids)->get();
        abort_if($users->count() !== count($ids), 422, 'Un des membres choisis n\'existe pas.');
        foreach ($users as $u) {
            abort_if(! $u->is_active || $u->is_banned, 422, "{$u->full_name} n'est pas disponible.");
            abort_if($me->isBlockedWith($u), 403, "Vous ne pouvez pas ajouter {$u->full_name}.");
        }
    }

    private function join(Conversation $conversation, int $userId): void
    {
        $existe = $conversation->participants()->where('users.id', $userId)->exists();
        if ($existe) {
            $conversation->participants()->updateExistingPivot($userId, ['left_at' => null, 'role' => 'member', 'is_archived' => false, 'joined_at' => now(), 'last_read_at' => now()]);
        } else {
            $conversation->participants()->attach($userId, ['role' => 'member', 'last_read_at' => now()]);
        }
    }

    private function conversationByToken(string $token): Conversation
    {
        abort_if(strlen($token) < 16, 404);
        return Conversation::where('type', 'group')->where('is_active', true)->whereNotNull('link_token')->where('link_token', $token)->firstOrFail();
    }

    private function formatConversation(Conversation $conv, User $user, ?Message $last = null, ?int $unread = null): array
    {
        $other = $conv->type === 'private'
            ? $conv->participants->firstWhere('id', '!=', $user->id)
            : null;
        return [
            'id'            => $conv->id,
            'type'          => $conv->type,
            'name'          => $conv->type === 'private' ? $other?->full_name : $conv->name,
            'avatar'        => $conv->type === 'private' ? ($conv->listing?->first_image_url ?? $other?->avatar_url) : $conv->avatar_url,
            // Discussion d'une annonce Marketplace : le produit s'affiche sous le nom (une discussion par produit)
            'listing_title' => $conv->listing?->title,
            'is_online'     => $other?->is_online,
            'last_message'  => $last ? ($last->content ?: ($last->attachment ? '📎 Pièce jointe' : ($last->gif_url ? 'GIF' : null))) : null,
            'last_at'       => $last?->created_at,
            'unread_count'  => $unread ?? $conv->unreadCountFor($user->id),
            'is_muted'      => (bool) $conv->pivot->is_muted,
        ];
    }
}
