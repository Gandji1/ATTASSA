<?php
namespace App\Http\Controllers;
use App\Models\Group;
use App\Models\GroupAnnouncement;
use App\Models\GroupBan;
use App\Models\GroupMember;
use App\Models\GroupSection;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class GroupController extends Controller
{
    private const MAX_ANNOUNCEMENTS = 5;

    public function index() {
        if (! Auth::check()) return app(\App\Http\Controllers\VisiteurController::class)->groups();
        $user = Auth::user();
        $mine = Group::whereIn('id', $user->groupMemberships()->where('status', 'approved')->select('group_id'))->get();
        return view('groups.index', [
            'myGroups'    => $mine,
            'suggestions' => Group::public()->where('is_active', true)->whereNotIn('id', $mine->pluck('id'))->inRandomOrder()->limit(10)->get(),
        ]);
    }

    public function show(Request $request, Group $group) {
        if (! Auth::check()) return app(\App\Http\Controllers\VisiteurController::class)->group($group);
        $user   = Auth::user();
        $section = $request->filled('section') ? $group->sections()->whereKey($request->integer('section'))->first() : null;
        $member = $group->members()->where('user_id', $user->id)->first();
        if ($group->privacy === 'secret' && !($member && $member->status === 'approved')) abort(404);

        $isMember = $member && $member->status === 'approved';
        $canSee   = $isMember || $group->privacy === 'public';
        $banned   = $group->activeBan($user->id);

        return view('groups.show', [
            'group'         => $group->load('owner'),
            'member'        => $member,
            'isMember'      => $isMember,
            'isStaff'       => $isMember && in_array($member->role, ['admin', 'moderator'], true),
            'ban'           => $banned,
            'announcements' => $canSee ? $group->announcements()->with('post.user', 'post.media')->latest()->get() : collect(),
            'sections'      => $canSee ? $group->sections()->withCount('posts')->get() : collect(),
            'section'       => $section,
            'posts'         => $canSee ? $group->posts()->when($section, fn ($q) => $q->where('group_section_id', $section->id))->with('user', 'media', 'reactions')->latest()->paginate(15)->withQueryString() : collect(),
            'membersCount'  => $group->members_count,
        ]);
    }

    /** Nombre de membres connectés et quelques visages (actualisé par la page du groupe toutes les minutes). */
    public function online(Group $group) {
        $user = Auth::user();
        abort_unless($group->privacy === 'public' || $group->isMember($user->id), 404);
        $faces = $group->onlineMembersQuery()->where('users.id', '!=', $user->id)->orderByDesc('users.last_seen_at')->limit(6)
            ->get(['users.id', 'users.first_name', 'users.last_name', 'users.username', 'users.avatar'])
            ->map(fn ($u) => ['name' => $u->full_name, 'avatar' => $u->avatar_url, 'url' => $u->profile_url]);
        return response()->json(['online' => $group->onlineMembersCount(), 'members' => (int) $group->members_count, 'faces' => $faces]);
    }

    public function members(Group $group) {
        $user = Auth::user();
        abort_unless($group->privacy !== 'secret' || $group->isMember($user->id), 404);
        $isAdmin = $group->isStaff($user->id);
        return view('groups.members', [
            'group'          => $group,
            'isAdmin'        => $isAdmin,
            'isOwner'        => $group->user_id === $user->id,
            'members'        => $group->approvedMembers()->with('user')->orderByRaw("case role when 'admin' then 0 when 'moderator' then 1 else 2 end")->paginate(30),
            'pendingMembers' => $isAdmin ? $group->members()->where('status', 'pending')->with('user')->get() : collect(),
            'bans'           => $isAdmin ? $group->bans()->with('user', 'bannedBy')->latest()->get() : collect(),
        ]);
    }

    public function create() { return view('groups.create'); }

    public function store(Request $request) {
        $validated = $request->validate([
            'name'     =>'required|string|max:100',
            'privacy'  =>'required|in:public,private,secret',
            'description'=>'nullable|string|max:3000',
            'category' =>'nullable|string|max:80',
        ]);
        $group = Auth::user()->groups()->create([...$validated,'slug'=>$this->uniqueSlug($request->name)]);
        $group->members()->create(['user_id'=>Auth::id(),'role'=>'admin','status'=>'approved','approved_at'=>now()]);
        $group->increment('members_count');
        return response()->json(['group_id'=>$group->id,'slug'=>$group->slug], 201);
    }

    public function join(Request $request, Group $group) {
        abort_if($group->privacy === 'secret', 403);
        $user = Auth::user();
        if ($ban = $group->activeBan($user->id)) {
            abort(403, 'Vous avez été exclu de ce groupe'.($ban->banned_until ? ' jusqu\'au '.$ban->banned_until->format('d/m/Y') : ' définitivement').'.');
        }
        if ($group->members()->where('user_id', $user->id)->exists()) {
            return response()->json(['status' => $group->isMember($user->id) ? 'already_member' : 'pending']);
        }
        // Questions d'adhésion : une réponse à chacune
        $answers = null;
        if (! empty($group->questions)) {
            $request->validate(['answers' => 'required|array', 'answers.*' => 'nullable|string|max:500']);
            $given = array_values((array) $request->input('answers'));
            $answers = [];
            foreach (array_values($group->questions) as $i => $q) {
                $a = trim((string) ($given[$i] ?? ''));
                abort_if($a === '', 422, 'Répondez à toutes les questions pour rejoindre le groupe.');
                $answers[] = ['question' => $q, 'answer' => $a];
            }
        }
        $status = $group->approval === 'auto' ? 'approved' : 'pending';
        $group->members()->create(['user_id'=>$user->id,'status'=>$status,'approved_at'=>$status==='approved' ? now():null,'question_answers'=>$answers]);
        if ($status === 'approved') $group->increment('members_count');
        return response()->json(['status'=>$status]);
    }

    public function leave(Group $group) {
        $me = Auth::user();
        abort_if($group->user_id === $me->id, 400, 'Le créateur ne peut pas quitter.');
        $membership = $group->members()->where('user_id', $me->id)->first();
        abort_unless($membership, 404);
        $wasApproved = $membership->status === 'approved';
        $membership->delete();
        if ($wasApproved) $group->decrement('members_count');
        return response()->json(['left'=>true]);
    }

    public function approveRequest(Group $group, GroupMember $member) {
        abort_unless($group->isStaff(Auth::id()), 403);
        abort_unless($member->group_id === $group->id && $member->status === 'pending', 404);
        abort_if($group->isBanned($member->user_id), 422, 'Ce membre est exclu du groupe.');
        $member->update(['status'=>'approved','approved_at'=>now()]);
        $group->increment('members_count');
        $member->user->notify(new \App\Notifications\GroupRequestApproved($group));
        return response()->json(['approved'=>true]);
    }

    public function rejectRequest(Group $group, GroupMember $member) {
        abort_unless($group->isStaff(Auth::id()), 403);
        abort_unless($member->group_id === $group->id && $member->status === 'pending', 404);
        $member->delete();
        return response()->json(['rejected'=>true]);
    }

    /**
     * Exclusion : définitive ou temporaire. Un modérateur ne peut exclure que des membres ;
     * un administrateur peut exclure des modérateurs ; le créateur du groupe est intouchable.
     */
    public function ban(Request $request, Group $group, User $user) {
        $data = $request->validate(['reason' => 'nullable|string|max:255', 'duration_days' => 'nullable|integer|min:1|max:3650']);
        $me = Auth::id();
        $myRole = $group->userRole($me);
        abort_unless(in_array($myRole, ['admin', 'moderator'], true), 403);
        abort_if($user->id === $me, 422, 'Vous ne pouvez pas vous exclure vous-même.');
        abort_if($user->id === $group->user_id, 403, 'Le créateur du groupe ne peut pas être exclu.');

        $targetRole = $group->userRole($user->id);
        abort_if($targetRole === 'admin' && $myRole !== 'admin', 403, 'Seul un administrateur peut exclure un administrateur.');
        abort_if($targetRole === 'admin' && $myRole === 'admin' && $me !== $group->user_id, 403, 'Seul le créateur peut exclure un administrateur.');
        abort_if($targetRole === 'moderator' && $myRole !== 'admin', 403, 'Seul un administrateur peut exclure un modérateur.');

        $ban = DB::transaction(function () use ($group, $user, $data, $me) {
            $membership = $group->members()->where('user_id', $user->id)->first();
            if ($membership) {
                $wasApproved = $membership->status === 'approved';
                $membership->delete();
                if ($wasApproved) $group->decrement('members_count');
            }
            return GroupBan::updateOrCreate(['group_id' => $group->id, 'user_id' => $user->id], [
                'banned_by' => $me, 'reason' => $data['reason'] ?? null,
                'banned_until' => isset($data['duration_days']) ? now()->addDays($data['duration_days']) : null,
            ]);
        });

        $user->notify(new \App\Notifications\GroupBanned($group, $ban));
        return response()->json(['banned' => true, 'until' => $ban->banned_until]);
    }

    public function unban(Group $group, User $user) {
        abort_unless($group->isStaff(Auth::id()), 403);
        $group->bans()->where('user_id', $user->id)->delete();
        return response()->json(['unbanned' => true]);
    }

    /** Épingle une publication du groupe comme annonce (en haut du groupe, avec notification aux membres). */
    // ─── Rubriques du groupe ─────────────────────────────────────────────────
    private const MAX_SECTIONS = 20;
    private const MAX_QUESTIONS = 3;
    private const MAX_MEMBERS_TO_GO_PUBLIC = 5000;

    public function storeSection(Request $request, Group $group) {
        abort_unless($group->isStaff(Auth::id()), 403);
        $data = $request->validate(['name' => 'required|string|max:60', 'description' => 'nullable|string|max:300']);
        abort_if($group->sections()->count() >= self::MAX_SECTIONS, 422, 'Maximum '.self::MAX_SECTIONS.' rubriques par groupe.');
        abort_if($group->sections()->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->exists(), 422, 'Une rubrique porte déjà ce nom.');
        $section = $group->sections()->create($data + ['sort_order' => (int) $group->sections()->max('sort_order') + 1]);
        return response()->json($section, 201);
    }

    public function updateSection(Request $request, Group $group, GroupSection $section) {
        abort_unless($group->isStaff(Auth::id()), 403);
        abort_unless($section->group_id === $group->id, 404);
        $data = $request->validate(['name' => 'sometimes|required|string|max:60', 'description' => 'nullable|string|max:300', 'sort_order' => 'sometimes|integer|min:0|max:1000']);
        if (isset($data['name'])) {
            abort_if($group->sections()->where('id', '!=', $section->id)->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->exists(), 422, 'Une rubrique porte déjà ce nom.');
        }
        $section->update($data);
        return response()->json($section);
    }

    /** Supprimer une rubrique : ses publications restent dans le groupe, simplement « sans rubrique ». */
    public function destroySection(Group $group, GroupSection $section) {
        abort_unless($group->isStaff(Auth::id()), 403);
        abort_unless($section->group_id === $group->id, 404);
        $section->delete();
        return response()->json(['deleted' => true]);
    }

    /** Classer une publication du groupe dans une rubrique (ou la sortir de sa rubrique avec section_id vide) : équipe du groupe ou auteur. */
    public function moveToSection(Request $request, Group $group, Post $post) {
        abort_unless($post->postable_type === Group::class && (int) $post->postable_id === $group->id, 404);
        abort_unless($group->isStaff(Auth::id()) || $post->user_id === Auth::id(), 403);
        $data = $request->validate(['section_id' => 'nullable|integer']);
        $section = null;
        if (! empty($data['section_id'])) {
            $section = $group->sections()->whereKey($data['section_id'])->first();
            abort_unless($section, 422, 'Rubrique introuvable dans ce groupe.');
        }
        $post->forceFill(['group_section_id' => $section?->id])->save();
        return response()->json(['section_id' => $section?->id]);
    }

    public function pinAnnouncement(Group $group, Post $post) {
        abort_unless($group->isStaff(Auth::id()), 403);
        abort_unless($post->postable_type === Group::class && (int) $post->postable_id === $group->id, 404);
        abort_if($group->announcements()->count() >= self::MAX_ANNOUNCEMENTS && !$group->announcements()->where('post_id', $post->id)->exists(),
            422, 'Maximum '.self::MAX_ANNOUNCEMENTS.' annonces épinglées.');

        $annonce = GroupAnnouncement::firstOrCreate(['group_id' => $group->id, 'post_id' => $post->id], ['pinned_by' => Auth::id()]);

        if ($annonce->wasRecentlyCreated) {
            $recipients = User::whereIn('id', $group->approvedMembers()->where('user_id', '!=', Auth::id())->select('user_id'))->get();
            dispatch(fn () => Notification::send($recipients, new \App\Notifications\GroupAnnouncementPosted($group, $post)))->afterResponse();
        }
        return response()->json(['pinned' => true], $annonce->wasRecentlyCreated ? 201 : 200);
    }

    public function unpinAnnouncement(Group $group, Post $post) {
        abort_unless($group->isStaff(Auth::id()), 403);
        $group->announcements()->where('post_id', $post->id)->delete();
        return response()->json(['pinned' => false]);
    }

    public function update(Request $request, Group $group) {
        $this->authorizeAdmin($group);
        $data = $request->validate([
            'name'        => 'sometimes|required|string|max:100',
            'description' => 'nullable|string|max:3000',
            'category'    => 'nullable|string|max:80',
            'location'    => 'nullable|string|max:150',
            'privacy'     => 'sometimes|in:public,private,secret',
            'approval'    => 'sometimes|in:auto,manual',
            'rules'       => 'nullable|array|max:15',
            'rules.*'     => 'nullable|string|max:300',
            'questions'   => 'nullable|array|max:'.self::MAX_QUESTIONS,
            'questions.*' => 'nullable|string|max:200',
        ]);
        // Comme sur Facebook : un groupe qui compte déjà beaucoup de membres ne peut plus devenir public
        if (($data['privacy'] ?? $group->privacy) === 'public' && $group->privacy !== 'public' && $group->members_count > self::MAX_MEMBERS_TO_GO_PUBLIC) {
            abort(422, 'Un groupe de plus de '.number_format(self::MAX_MEMBERS_TO_GO_PUBLIC, 0, ',', ' ').' membres ne peut plus passer en public.');
        }
        foreach (['rules', 'questions'] as $k) {
            if (array_key_exists($k, $data)) $data[$k] = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $data[$k] ?? []), 'strlen')) ?: null;
        }
        $group->update($data);
        return response()->json(['success'=>true]);
    }

    private function authorizeAdmin(Group $group): void {
        abort_unless($group->userRole(Auth::id()) === 'admin' || $group->user_id === Auth::id(), 403, "Seuls les administrateurs du groupe peuvent faire cela.");
    }

    public function updateAvatar(Request $request, Group $group) {
        $this->authorizeAdmin($group);
        $request->validate(['avatar' => 'required|image|max:5120']);
        $old = $group->avatar;
        $path = app(\App\Services\ImageProcessor::class)->storePath($request->file('avatar'), 'groups/avatars', 'avatar');
        $group->update(['avatar' => $path]);
        $this->forget($old);
        return response()->json(['avatar_url' => $group->avatar_url]);
    }

    public function updateCover(Request $request, Group $group) {
        $this->authorizeAdmin($group);
        $request->validate(['cover' => 'required|image|max:10240']);
        $old = $group->cover_photo;
        $path = app(\App\Services\ImageProcessor::class)->storePath($request->file('cover'), 'groups/covers', 'cover');
        $group->update(['cover_photo' => $path]);
        $this->forget($old);
        return response()->json(['cover_url' => $group->cover_url]);
    }

    public function removeAvatar(Group $group) {
        $this->authorizeAdmin($group);
        $old = $group->avatar; $group->update(['avatar' => null]); $this->forget($old);
        return response()->json(['avatar_url' => $group->avatar_url]);
    }

    public function removeCover(Group $group) {
        $this->authorizeAdmin($group);
        $old = $group->cover_photo; $group->update(['cover_photo' => null]); $this->forget($old);
        return response()->json(['cover_url' => $group->cover_url]);
    }

    private function forget(?string $path): void {
        if ($path && ! str_starts_with($path, 'http')) \Illuminate\Support\Facades\Storage::disk(media_disk())->delete($path);
    }

    /** Paramètres du groupe : administrateurs du groupe seulement (nom, description, règles, suppression par le créateur). */
    public function settings(Group $group) {
        abort_unless($group->userRole(Auth::id()) === 'admin' || $group->user_id === Auth::id(), 403);
        return view('groups.settings', compact('group'));
    }

    /** Suppression du groupe par son créateur (ou un administrateur de la plateforme). */
    public function destroy(Group $group) {
        abort_unless($group->user_id === Auth::id() || Auth::user()->hasRole(['super-admin', 'admin']), 403);
        \App\Support\Audit::log('delete_group', $group, ['name' => $group->name, 'by' => 'owner']);
        $group->delete();
        return response()->json(['deleted' => true]);
    }

    private function uniqueSlug(string $name): string {
        $slug = Str::slug($name);
        $i = 1;
        while (Group::where('slug', $slug)->exists()) $slug = Str::slug($name).'-'.$i++;
        return $slug;
    }
}
