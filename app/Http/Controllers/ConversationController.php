<?php
namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Messaging\Messagerie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConversationController extends Controller
{
    public function __construct(private Messagerie $messagerie) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $this->messagerie->distribuer($user->id);
        $archived = $request->boolean('archived');
        $conversations = $this->discussions($user, $archived);
        $archivedCount = $archived ? null : $user->conversations()->wherePivot('is_archived', true)->count();
        return view('messages.index', compact('conversations', 'archived', 'archivedCount'));
    }

    /** La même liste, pour la rafraîchir sans recharger la page. */
    public function liste(Request $request)
    {
        $this->messagerie->distribuer(Auth::id());

        $archived = $request->boolean('archived');
        $conversations = $this->discussions(Auth::user(), $archived);
        // Des lignes prêtes à afficher ; la liste brute pour le choix des destinataires d'un transfert
        if ($request->expectsJson()) return response()->json($conversations->map(fn ($c) => \Illuminate\Support\Arr::only($c, ['id', 'name', 'avatar', 'type']))->values());

        return view('messages._lignes', ['conversations' => $conversations, 'archived' => $archived, 'actif' => $request->integer('actif') ?: null]);
    }

    /** Les discussions d'un membre : épinglées d'abord, puis par dernier message visible. */
    private function discussions(User $user, bool $archived): \Illuminate\Support\Collection
    {
        $conversations = $user->conversations()
            ->with('participants', 'listing.images')
            ->wherePivot('is_archived', $archived)
            ->get();
        // Dernier message VISIBLE par ce membre : un message qu'il a supprimé « pour moi » ne doit plus apparaître dans l'aperçu
        $derniers = $this->messagerie->filtrer(Message::query(), $user->id)
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', $user->id))
            ->whereIn('messages.conversation_id', $conversations->pluck('id'))
            ->whereColumn('messages.id', '>', 'cp.cleared_upto')
            ->groupBy('messages.conversation_id')
            ->selectRaw('max(messages.id)');
        $last = Message::with('reads', 'deliveries', 'sender:id,first_name,last_name')->whereIn('id', $derniers)->get()->keyBy('conversation_id');
        // Messages non lus de toutes les conversations en UNE requête (et non une par conversation).
        $unread = $this->messagerie->nonLus($user->id, $conversations->pluck('id')->all());

        return $conversations
            // Une discussion supprimée ne revient qu'avec un nouveau message
            ->reject(fn ($c) => $c->pivot->hidden_at && ! $last->has($c->id))
            ->map(fn ($c) => $this->formatConversation($c, $user, $last->get($c->id), (int) ($unread[$c->id] ?? 0)))
            ->sortByDesc(fn ($c) => [$c['pinned'] ? 1 : 0, $c['ordre']])
            ->values();
    }

    /** Nombre total de messages non lus (conversations en sourdine exclues) : pastille de la messagerie. */
    public function unreadCount()
    {
        // Ce relevé vient de l'application du membre : ce qui l'attendait est désormais « distribué »
        $this->messagerie->distribuer(Auth::id());
        $muettes = DB::table('conversation_participants')->where('user_id', Auth::id())->where('is_muted', true)
            ->where(fn ($q) => $q->whereNull('muted_until')->orWhere('muted_until', '>', now()))->pluck('conversation_id')->all();
        $n = $this->messagerie->nonLus(Auth::id())->except($muettes)->sum();

        return response()->json(['count' => min((int) $n, 99)]);
    }

    public function show(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $user = Auth::user();
        $this->messagerie->distribuer($user->id);
        // La date de la dernière visite sert à placer le repère « messages non lus »
        $vu = $conversation->participants()->where('users.id', $user->id)->first()?->pivot;
        $nonLus = (int) ($this->messagerie->nonLus($user->id, [$conversation->id])[$conversation->id] ?? 0);
        // Préparation pour le hors ligne : la discussion n'est pas considérée comme lue tant qu'elle n'est pas ouverte
        if (! request()->headers->has('X-Attasa-Prefetch')) {
            $conversation->participants()->updateExistingPivot($user->id, ['last_read_at' => now(), 'marked_unread' => false]);
        }

        $conversation->load('participants', 'listing.images');
        $membres = $conversation->participants->filter(fn ($u) => ! $u->pivot->left_at)->map(fn ($u) => [
            'id' => $u->id, 'name' => $u->full_name, 'first_name' => $u->first_name, 'username' => $u->username, 'avatar_url' => $u->avatar_url,
            'role' => $u->pivot->role, 'joined_at' => $u->pivot->joined_at ? \Illuminate\Support\Carbon::parse($u->pivot->joined_at)->toIso8601String() : null,
        ])->values();

        return view('messages.show', [
            'conversation'  => $conversation,
            'membres'       => $membres,
            'conversations' => $this->discussions($user, (bool) $vu?->is_archived),
            'archived'      => (bool) $vu?->is_archived,
            'archivedCount' => null,
            'nonLus'        => $nonLus,
        ]);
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
        $rows = $this->messagerie->filtrer(Message::query(), $me->id)
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', $me->id)->whereNull('cp.left_at'))
            ->where('messages.is_deleted_for_all', false)
            ->where('messages.type', '!=', 'system')
            ->whereColumn('messages.id', '>', 'cp.cleared_upto')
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
            $existing->participants()->updateExistingPivot($me->id, ['is_archived' => false, 'hidden_at' => null]);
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
        $this->messagerie->information($conv, $me->id, $me->first_name.' a créé le groupe « '.$conv->name.' »');
        return response()->json(['conversation_id' => $conv->id], 201);
    }

    /** Infos de la conversation (membres, rôles, épingles, lien d'invitation pour les administrateurs). */
    public function info(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $me = Auth::id();
        $members = $conversation->activeParticipants()->get();
        $mine = $members->firstWhere('id', $me);
        $pinned = \App\Models\PinnedMessage::with('message')->where('conversation_id', $conversation->id)->latest('id')->get()
            ->filter(fn ($p) => $p->message && ! $p->message->is_deleted_for_all)
            ->map(fn ($p) => ['message_id' => $p->message_id, 'text' => Str::limit(Messagerie::apercu($p->message), 80)])->values();
        $isAdmin = $mine?->pivot->role === 'admin';
        $other = $conversation->type === 'private' ? $members->firstWhere('id', '!=', $me) : null;
        $muette = $mine?->pivot->is_muted && (! $mine->pivot->muted_until || \Illuminate\Support\Carbon::parse($mine->pivot->muted_until)->isFuture());

        return response()->json([
            'id' => $conversation->id, 'type' => $conversation->type, 'name' => $conversation->name, 'description' => $conversation->description,
            'avatar_url' => $conversation->avatar_url, 'created_by' => $conversation->created_by,
            'my_role' => $mine?->pivot->role, 'is_muted' => (bool) $muette, 'muted_until' => $muette ? $mine->pivot->muted_until : null,
            'is_archived' => (bool) $mine?->pivot->is_archived, 'is_pinned' => (bool) $mine?->pivot->pinned_at,
            'is_favorite' => (bool) $mine?->pivot->is_favorite,
            'ephemeral_seconds' => (int) $conversation->ephemeral_seconds, 'admins_only' => (bool) $conversation->admins_only,
            'invite_url' => ($conversation->type === 'group' && $isAdmin && $conversation->link_token) ? route('conversations.join.show', $conversation->link_token) : null,
            'members' => $members->map(fn ($u) => ['id' => $u->id, 'name' => $u->full_name, 'username' => $u->username, 'avatar_url' => $u->avatar_url,
                'role' => $u->pivot->role, 'is_me' => $u->id === $me, 'joined_at' => $u->pivot->joined_at])->values(),
            'other' => $other ? ['id' => $other->id, 'username' => $other->username, 'name' => $other->full_name,
                'blocked' => Auth::user()->hasBlockedUser($other)] : null,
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
        $avant = $conversation->only(['name', 'description', 'avatar']);
        $conversation->update(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data));
        $qui = Auth::user()->first_name;
        if ($conversation->name !== $avant['name']) $this->messagerie->information($conversation, Auth::id(), $qui.' a renommé le groupe « '.$conversation->name.' »');
        if ($conversation->description !== $avant['description']) $this->messagerie->information($conversation, Auth::id(), $qui.' a modifié la description du groupe');
        if ($conversation->avatar !== $avant['avatar']) $this->messagerie->information($conversation, Auth::id(), $qui.' a changé la photo du groupe');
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
        if ($nouveaux->isNotEmpty()) {
            $noms = User::whereIn('id', $nouveaux)->get()->map->first_name->join(', ', ' et ');
            $this->messagerie->information($conversation, Auth::id(), Auth::user()->first_name.' a ajouté '.$noms);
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
        $this->messagerie->information($conversation, Auth::id(), Auth::user()->first_name.' a retiré '.$user->first_name);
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
        if ($role !== $cible->pivot->role) {
            $this->messagerie->information($conversation, Auth::id(), $role === 'admin'
                ? $user->first_name.' est désormais administrateur' : $user->first_name.' n\'est plus administrateur');
        }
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
            $this->messagerie->information($conv, Auth::id(), Auth::user()->first_name.' a rejoint le groupe grâce au lien d\'invitation');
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

    /** Sourdine : sans durée, on bascule ; « 8h », « 1w », « always » ou « off » pour choisir. */
    public function mute(Request $request, Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $duree = $request->validate(['duration' => 'nullable|in:8h,1w,always,off'])['duration'] ?? null;
        $pivot = $conversation->participants()->where('users.id', Auth::id())->first()->pivot;
        $muette = $duree ? $duree !== 'off' : ! ($pivot->is_muted && (! $pivot->muted_until || \Illuminate\Support\Carbon::parse($pivot->muted_until)->isFuture()));
        $jusqua = match ($duree) { '8h' => now()->addHours(8), '1w' => now()->addWeek(), default => null };
        $conversation->participants()->updateExistingPivot(Auth::id(), ['is_muted' => $muette, 'muted_until' => $muette ? $jusqua : null]);
        return response()->json(['muted' => $muette, 'muted_until' => $jusqua?->toIso8601String()]);
    }

    /** Épingler la discussion en haut de sa liste (trois au maximum). */
    public function pinChat(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $mien = fn () => DB::table('conversation_participants')->where('user_id', Auth::id());
        $epinglee = (bool) $mien()->where('conversation_id', $conversation->id)->value('pinned_at');
        abort_if(! $epinglee && $mien()->whereNull('left_at')->whereNotNull('pinned_at')->count() >= 3, 422, 'Trois discussions épinglées au maximum.');
        $mien()->where('conversation_id', $conversation->id)->update(['pinned_at' => $epinglee ? null : now()]);
        return response()->json(['pinned' => ! $epinglee]);
    }

    public function favorite(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $q = DB::table('conversation_participants')->where('user_id', Auth::id())->where('conversation_id', $conversation->id);
        $favorite = ! $q->value('is_favorite');
        $q->update(['is_favorite' => $favorite]);
        return response()->json(['favorite' => $favorite]);
    }

    /** Marquer comme non lue (ou de nouveau comme lue). */
    public function markUnread(Request $request, Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $nonLue = $request->boolean('unread', true);
        DB::table('conversation_participants')->where('user_id', Auth::id())->where('conversation_id', $conversation->id)
            ->update(['marked_unread' => $nonLue] + ($nonLue ? [] : ['last_read_at' => now()]));
        return response()->json(['unread' => $nonLue]);
    }

    /** Effacer les messages pour soi ; avec « delete », la discussion quitte aussi la liste. Les autres gardent tout. */
    public function clear(Request $request, Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $supprimer = $request->boolean('delete');
        DB::table('conversation_participants')->where('user_id', Auth::id())->where('conversation_id', $conversation->id)->update([
            'cleared_upto' => (int) $conversation->messages()->withTrashed()->max('id'),
            'last_read_at' => now(), 'marked_unread' => false,
        ] + ($supprimer ? ['hidden_at' => now(), 'pinned_at' => null, 'is_favorite' => false] : []));
        return response()->json(['cleared' => true]);
    }

    /** Messages éphémères et, pour un groupe, « seuls les administrateurs écrivent ». */
    public function settings(Request $request, Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $data = $request->validate(['ephemeral_seconds' => 'nullable|in:0,86400,604800,7776000', 'admins_only' => 'nullable|boolean']);
        $qui = Auth::user()->first_name;
        if ($request->filled('ephemeral_seconds')) {
            if ($conversation->type === 'group') $this->requireGroupAdmin($conversation);
            $sec = (int) $data['ephemeral_seconds'];
            if ($sec !== (int) $conversation->ephemeral_seconds) {
                $conversation->update(['ephemeral_seconds' => $sec ?: null]);
                $libelle = [86400 => '24 heures', 604800 => '7 jours', 7776000 => '90 jours'][$sec] ?? null;
                $this->messagerie->information($conversation, Auth::id(), $libelle
                    ? "$qui a activé les messages éphémères : les nouveaux messages disparaîtront après $libelle"
                    : "$qui a désactivé les messages éphémères");
            }
        }
        if ($request->has('admins_only')) {
            $this->requireGroupAdmin($conversation);
            $seuls = $request->boolean('admins_only');
            if ($seuls !== (bool) $conversation->admins_only) {
                $conversation->update(['admins_only' => $seuls]);
                $this->messagerie->information($conversation, Auth::id(), $seuls
                    ? "$qui a réservé l'envoi de messages aux administrateurs" : "$qui a autorisé tous les membres à écrire");
            }
        }
        return response()->json(['ephemeral_seconds' => (int) $conversation->ephemeral_seconds, 'admins_only' => (bool) $conversation->admins_only]);
    }

    /** En ligne / vu à… (relevé régulièrement par la discussion ouverte). */
    public function presence(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $this->messagerie->distribuer(Auth::id());
        $autres = $conversation->activeParticipants()->where('users.id', '!=', Auth::id())->get();
        $other = $conversation->type === 'private' ? $autres->first() : null;

        return response()->json([
            'online'    => (bool) $other?->is_online,
            'last_seen' => $other && $other->show_online_status ? $other->last_seen_at?->toIso8601String() : null,
            'online_count' => $conversation->type === 'group' ? $autres->filter->is_online->count() : 0,
        ]);
    }

    /** Recherche à l'intérieur d'une discussion. */
    public function searchIn(Request $request, Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $q = $request->validate(['q' => 'required|string|min:2|max:100'])['q'];
        $like = '%'.addcslashes(trim($q), '%_\\').'%';
        $rows = $this->messagerie->visibles($conversation, Auth::id())->with('sender:id,first_name,last_name')
            ->where('is_deleted_for_all', false)->where('type', '!=', 'system')
            ->whereLike('content', $like)->orderByDesc('messages.id')->limit(50)->get();

        return response()->json($rows->map(fn ($m) => ['id' => $m->id, 'snippet' => Str::limit($m->content, 90), 'name' => $m->sender?->first_name, 'created_at' => $m->created_at])->values());
    }

    /** Photos, vidéos, documents et liens échangés. */
    public function media(Request $request, Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $onglet = $request->input('tab', 'medias');
        $q = $this->messagerie->visibles($conversation, Auth::id())->where('is_deleted_for_all', false);
        match ($onglet) {
            'docs'  => $q->whereIn('type', ['file', 'audio']),
            'liens' => $q->where('type', 'text')->whereLike('content', '%http%'),
            default => $q->whereIn('type', ['image', 'video', 'gif'])->where(fn ($w) => $w->whereNotNull('attachment')->orWhereNotNull('gif_url')),
        };

        return response()->json($q->orderByDesc('messages.id')->limit(120)->get()->map(fn ($m) => [
            'id' => $m->id, 'type' => $m->type, 'url' => $m->attachment_url ?: $m->gif_url, 'name' => $m->attachment_name,
            'size' => $m->attachment_size, 'link' => \App\Services\Messaging\ApercuDeLien::premierLien($m->content), 'created_at' => $m->created_at,
        ])->values());
    }

    /** La discussion en fichier texte, datée ligne à ligne : une trace que le membre peut garder. */
    public function export(Conversation $conversation)
    {
        $this->authorizeParticipant($conversation);
        $fuseau = config('app.timezone');
        $me = Auth::id();

        return response()->streamDownload(function () use ($conversation, $me, $fuseau) {
            echo 'Discussion exportée le '.now($fuseau)->format('d/m/Y H:i')." (heure $fuseau)\n\n";
            $this->messagerie->visibles($conversation, $me)->with('sender:id,first_name,last_name')
                ->chunkById(500, function ($lot) use ($fuseau) {
                    foreach ($lot as $m) {
                        $quand = $m->created_at->copy()->setTimezone($fuseau)->format('d/m/Y H:i');
                        $qui = $m->type === 'system' ? '' : ($m->sender?->full_name.' : ');
                        $texte = $m->is_deleted_for_all ? 'Message supprimé' : ($m->type === 'text' || $m->type === 'system' ? $m->content : Messagerie::apercu($m));
                        $fichier = $m->attachment_url ? ' — '.url($m->attachment_url) : '';
                        echo "[$quand] $qui$texte".($m->edited_at ? ' (modifié)' : '').$fichier."\n";
                    }
                }, 'messages.id', 'id');
        }, 'discussion-'.$conversation->id.'.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Messages marqués comme importants, toutes discussions confondues. */
    public function starred()
    {
        $me = Auth::user();
        $messages = $this->messagerie->filtrer(Message::query(), $me->id)
            ->join('message_stars as s', fn ($j) => $j->on('s.message_id', '=', 'messages.id')->where('s.user_id', $me->id))
            ->join('conversation_participants as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', $me->id)->whereNull('cp.left_at'))
            ->where('messages.is_deleted_for_all', false)
            ->whereColumn('messages.id', '>', 'cp.cleared_upto')
            ->orderByDesc('s.id')->select('messages.*')->with('sender', 'conversation.participants')->paginate(30);

        return view('messages.starred', compact('messages'));
    }

    /** Journal des appels. */
    public function calls()
    {
        $me = Auth::user();
        $calls = \App\Models\Call::where('is_room', false)
            ->whereHas('participants', fn ($q) => $q->where('user_id', $me->id))
            ->with('initiator', 'participants', 'conversation.participants')
            ->latest('id')->paginate(30);

        return view('messages.calls', compact('calls', 'me'));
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
            $this->messagerie->information($conversation, Auth::id(), Auth::user()->first_name.' a quitté le groupe');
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
        // Les messages écrits avant son arrivée ne sont pas « à distribuer »
        $depuis = (int) $conversation->messages()->withTrashed()->max('id');
        if ($existe) {
            $conversation->participants()->updateExistingPivot($userId, ['left_at' => null, 'role' => 'member', 'is_archived' => false, 'joined_at' => now(), 'last_read_at' => now(), 'delivered_upto' => $depuis, 'hidden_at' => null]);
        } else {
            $conversation->participants()->attach($userId, ['role' => 'member', 'last_read_at' => now(), 'delivered_upto' => $depuis]);
        }
    }

    private function conversationByToken(string $token): Conversation
    {
        abort_if(strlen($token) < 16, 404);
        return Conversation::where('type', 'group')->where('is_active', true)->whereNotNull('link_token')->where('link_token', $token)->firstOrFail();
    }

    private function formatConversation(Conversation $conv, User $user, ?Message $last = null, int $unread = 0): array
    {
        $other = $conv->type === 'private'
            ? $conv->participants->firstWhere('id', '!=', $user->id)
            : null;
        $pivot = $conv->pivot;
        $mien = $last && $last->sender_id === $user->id && ! $last->is_deleted_for_all && ! in_array($last->type, Messagerie::INFOS, true);
        if ($last && $user->show_read_receipts === false) $last->setRelation('reads', collect());
        $muette = $pivot->is_muted && (! $pivot->muted_until || \Illuminate\Support\Carbon::parse($pivot->muted_until)->isFuture());
        $auteur = $last && $conv->type === 'group' && $last->type !== 'system' ? ($last->sender_id === $user->id ? 'Vous' : $last->sender?->first_name) : null;

        return [
            'id'            => $conv->id,
            'url'           => route('messages.show', $conv->id),
            'type'          => $conv->type,
            'name'          => ($conv->type === 'private' ? $other?->full_name : $conv->name) ?: 'Conversation',
            'avatar'        => ($conv->type === 'private' ? ($conv->listing?->first_image_url ?? $other?->avatar_url) : $conv->avatar_url) ?: asset($conv->type === 'group' ? 'images/default-group.svg' : 'images/default-avatar.svg'),
            // Discussion d'une annonce Marketplace : le produit s'affiche sous le nom (une discussion par produit)
            'listing_title' => $conv->listing?->title,
            'is_online'     => (bool) $other?->is_online,
            'last_id'       => $last?->id,
            'last_message'  => $last ? Str::limit(Messagerie::apercu($last), 90) : null,
            'last_author'   => $auteur,
            'last_mine'     => $mien,
            'last_status'   => $mien ? $this->messagerie->statut($last, $conv) : null,
            'last_at'       => $last?->created_at?->toIso8601String(),
            'ordre'         => ($last?->created_at ?? $conv->created_at)?->getTimestamp() * 1000000 + (int) $last?->id % 1000000,
            'unread_count'  => $unread,
            'marked_unread' => (bool) $pivot->marked_unread,
            'is_muted'      => (bool) $muette,
            'pinned'        => (bool) $pivot->pinned_at,
            'favorite'      => (bool) $pivot->is_favorite,
            'archived'      => (bool) $pivot->is_archived,
        ];
    }
}
