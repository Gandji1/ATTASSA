<?php
namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventCoOrganizer;
use App\Models\EventGuest;
use App\Models\Group;
use App\Models\Page;
use App\Models\User;
use App\Notifications\EventChanged;
use App\Notifications\EventInvited;
use App\Services\EventTicketService;
use App\Support\Ics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    public function __construct(private EventTicketService $tickets) {}

    public function index()
    {
        if (! Auth::check()) return app(\App\Http\Controllers\VisiteurController::class)->events();
        $me = Auth::user();
        $base = fn () => Event::visibleTo($me)->with('organizer:id,first_name,last_name,username,avatar');
        $responded = fn (string $status) => $base()->whereIn('events.id', EventGuest::select('event_id')->where('user_id', $me->id)->where('status', $status))
            ->where('events.starts_at', '>', now()->subHours(3))->orderBy('events.starts_at')->limit(50)->get();

        return view('events.index', [
            'going'      => $responded('going'),
            'interested' => $responded('interested'),
            'invited'    => $responded('invited'),
            'mine'       => Event::where('user_id', $me->id)->orWhereIn('id', EventCoOrganizer::select('event_id')->where('user_id', $me->id))
                                ->orderByDesc('starts_at')->limit(50)->get(),
            'past'       => $base()->whereIn('events.id', EventGuest::select('event_id')->where('user_id', $me->id)->where('status', 'going'))
                                ->where('events.starts_at', '<=', now()->subHours(3))->orderByDesc('events.starts_at')->limit(20)->get(),
            'upcoming'   => $base()->where('events.is_cancelled', false)->where('events.starts_at', '>', now())
                                ->whereNotIn('events.id', EventGuest::select('event_id')->where('user_id', $me->id))
                                ->where('events.user_id', '!=', $me->id)
                                ->orderBy('events.starts_at')->limit(30)->get(),
        ]);
    }

    public function show(Event $event)
    {
        if (! Auth::check()) return app(\App\Http\Controllers\VisiteurController::class)->event($event);
        $me = Auth::user();
        // Un événement privé n'existe pas pour qui n'a pas le droit de le voir
        abort_unless($me->can('view', $event), 404);
        $event->load('organizer', 'coOrganizers.user', 'eventable');

        $canEdit   = $me->can('update', $event);
        $guest     = EventGuest::where('event_id', $event->id)->where('user_id', $me->id)->first();
        $hiddenIds = $this->hiddenUserIds($me);

        return view('events.show', [
            'event'      => $event,
            'userStatus' => $guest?->status,
            'guest'      => $guest,
            'hasTicket'  => (bool) $guest?->ticket_paid,
            'canEdit'    => $canEdit,
            'canManage'  => $me->can('manage', $event),
            'canDelete'  => $me->can('delete', $event),
            'spotsLeft'  => $event->spotsLeft(),
            'going'      => $event->guests()->where('status', 'going')->whereNotIn('user_id', $hiddenIds)->with('user')->latest()->limit(12)->get(),
            'interested' => $event->interested_count,
            'friendsGoing' => $event->guests()->where('status', 'going')->whereIn('user_id', User::friendIdsOf($me->id))->count(),
            'refundHours'=> (int) config('monetization.event_refund_hours', 24),
        ]);
    }

    public function create(Request $request)
    {
        $me = Auth::user();
        return view('events.form', [
            'event'  => null,
            'pages'  => Page::where('user_id', $me->id)->orWhereIn('id', \App\Models\PageAdmin::select('page_id')->where('user_id', $me->id)->whereIn('role', ['admin', 'editor']))->get(['id', 'name']),
            'groups' => Group::whereIn('id', \App\Models\GroupMember::select('group_id')->where('user_id', $me->id)->where('status', 'approved'))->get(['id', 'name']),
            'preset' => ['eventable_type' => $request->query('for'), 'eventable_id' => $request->query('id')],
        ]);
    }

    public function edit(Event $event)
    {
        $this->authorize('update', $event);
        return view('events.form', ['event' => $event, 'pages' => collect(), 'groups' => collect(), 'preset' => []]);
    }

    private function rules(?Event $event): array
    {
        $min = (int) config('monetization.event_ticket_min', 100);
        return [
            'title'        => 'required|string|max:100',
            'description'  => 'nullable|string|max:10000',
            'type'         => 'required|in:in_person,online',
            'privacy'      => 'required|in:public,friends,private',
            'location_name'    => 'nullable|string|max:200|required_if:type,in_person',
            'location_address' => 'nullable|string|max:255',
            'online_link'  => 'nullable|url|max:300|required_if:type,online',
            'starts_at'    => ['required', 'date', $event ? 'after:2000-01-01' : 'after:now'],
            'ends_at'      => 'nullable|date|after:starts_at',
            'is_paid'      => 'nullable|boolean',
            'ticket_price' => "nullable|numeric|min:$min|max:10000000",
            'ticket_quantity' => 'nullable|integer|min:1|max:1000000',
            'ticket_url'   => 'nullable|url|max:300',
            'cover'        => 'nullable|image|max:10240',
        ];
    }

    public function store(Request $request)
    {
        $me = Auth::user();
        $request->validate(array_merge($this->rules(null), [
            'eventable_type' => 'nullable|in:user,page,group',
            'eventable_id'   => 'nullable|integer',
        ]));
        $data = $this->payload($request);

        $type = $request->input('eventable_type', 'user');
        $owner = null;
        if ($type === 'page') {
            $owner = Page::find($request->input('eventable_id'));
            abort_unless($owner && $me->can('publish', $owner), 422, 'Vous ne pouvez pas organiser un événement au nom de cette page.');
        } elseif ($type === 'group') {
            $owner = Group::find($request->input('eventable_id'));
            abort_unless($owner && $owner->isMember($me->id) && ! $owner->isBanned($me->id), 422, 'Vous devez être membre de ce groupe.');
        }
        if ($owner) abort_if($data['privacy'] === 'friends', 422, 'Un événement de page ou de groupe est public ou privé.');

        $event = DB::transaction(function () use ($data, $me, $owner, $request) {
            $event = Event::create($data + [
                'user_id' => $me->id, 'slug' => $this->uniqueSlug($data['title']),
                'eventable_type' => $owner ? get_class($owner) : User::class, 'eventable_id' => $owner?->id ?? $me->id,
            ]);
            if ($request->hasFile('cover')) $event->update(['cover_photo' => app(\App\Services\ImageProcessor::class)->storePath($request->file('cover'), 'events', 'event')]);
            EventGuest::create(['event_id' => $event->id, 'user_id' => $me->id, 'status' => 'going']);
            $event->recount();
            return $event;
        });
        app(\App\Services\FeedAnnouncementService::class)->publishSafely($event);
        return response()->json(['event_id' => $event->id, 'slug' => $event->slug], 201);
    }

    /** Champs communs à la création / modification, avec les règles de billetterie. */
    private function payload(Request $request): array
    {
        $d = $request->only(['title', 'description', 'type', 'privacy', 'location_name', 'location_address', 'online_link', 'starts_at', 'ends_at', 'ticket_price', 'ticket_quantity', 'ticket_url']);
        $d['is_paid'] = $request->boolean('is_paid');
        if (! $d['is_paid']) {
            $d['ticket_price'] = null; $d['ticket_url'] = null;
        } else {
            abort_if(empty($d['ticket_price']) && empty($d['ticket_url']), 422, 'Un événement payant a besoin d\'un prix de billet ou d\'un lien de billetterie.');
            abort_if(! empty($d['ticket_price']) && ! empty($d['ticket_url']), 422, 'Choisissez : billet payé sur Attasa (prix) ou billetterie externe (lien).');
        }
        if ($d['type'] === 'online') $d['location_address'] = null;
        foreach (['description', 'location_name', 'online_link', 'ends_at', 'ticket_quantity'] as $k) if (($d[$k] ?? null) === '') $d[$k] = null;
        return $d;
    }

    public function update(Request $request, Event $event)
    {
        $this->authorize('update', $event);
        abort_if($event->is_cancelled, 422, 'Rétablissez l\'événement avant de le modifier.');
        $rules = $this->rules($event);
        // La date n'est contrôlée « dans le futur » que si on la change
        $rules['starts_at'] = ['required', 'date'];
        $request->validate($rules);
        $data = $this->payload($request);

        $newStart = \Illuminate\Support\Carbon::parse($data['starts_at']);
        if (! $newStart->equalTo($event->starts_at)) {
            abort_if($newStart->isPast(), 422, 'La nouvelle date doit être dans le futur.');
            abort_if($event->hasStarted(), 422, 'Un événement commencé ne peut plus être déplacé.');
        }
        $sold = $event->guests()->where('ticket_paid', true)->count();
        abort_if($sold > 0 && (! $data['is_paid'] || (float) ($data['ticket_price'] ?? 0) <= 0), 422, 'Des billets sont déjà vendus : annulez l\'événement pour les rembourser avant de passer en gratuit ou en billetterie externe.');
        $going = $event->guests()->where('status', 'going')->count();
        abort_if(! empty($data['ticket_quantity']) && (int) $data['ticket_quantity'] < $going, 422, "La capacité ne peut pas être inférieure au nombre de participants ({$going}).");
        if ($sold > 0 && (float) $data['ticket_price'] !== (float) $event->ticket_price) {
            // Les billets déjà vendus gardent leur prix (ticket_amount) ; seul le prix à venir change
        }

        $watched = ['starts_at', 'ends_at', 'location_name', 'location_address', 'online_link', 'type'];
        $event->fill($data);
        $important = collect($watched)->contains(fn ($f) => $event->isDirty($f));
        if ($request->hasFile('cover')) {
            $old = $event->cover_photo;
            $event->cover_photo = app(\App\Services\ImageProcessor::class)->storePath($request->file('cover'), 'events', 'event');
            if ($old && ! str_starts_with($old, 'http')) Storage::disk(media_disk())->delete($old);
        }
        $event->save();

        if ($important) $this->notifyGuests($event, 'updated', ['going', 'interested', 'invited']);
        return response()->json(['success' => true, 'slug' => $event->slug]);
    }

    public function cancel(Request $request, Event $event)
    {
        $this->authorize('update', $event);
        $request->validate(['reason' => 'nullable|string|max:300']);
        abort_if($event->is_cancelled, 422, 'Cet événement est déjà annulé.');
        abort_if($event->isOver(), 422, 'Cet événement est terminé.');

        $refunds = [];
        DB::transaction(function () use ($event, $request, &$refunds) {
            $event->update(['is_cancelled' => true, 'cancelled_at' => now(), 'cancel_reason' => $request->input('reason')]);
            $refunds = $this->tickets->refundAll($event);
        });
        $this->notifyGuests($event, 'cancelled', ['going', 'interested', 'invited'], $refunds);
        return response()->json(['cancelled' => true, 'refunded' => count($refunds)]);
    }

    public function restore(Event $event)
    {
        $this->authorize('update', $event);
        abort_unless($event->is_cancelled, 422, 'Cet événement n\'est pas annulé.');
        abort_if($event->hasStarted(), 422, 'La date de début est passée : modifiez-la d\'abord en créant un nouvel événement.');
        $event->update(['is_cancelled' => false, 'cancelled_at' => null, 'cancel_reason' => null]);
        $this->notifyGuests($event, 'restored', ['going', 'interested']);
        return response()->json(['restored' => true]);
    }

    public function rsvp(Request $request, Event $event)
    {
        $me = Auth::user();
        abort_unless($me->can('view', $event), 404);
        $request->validate(['status' => 'required|in:going,interested,not_going']);
        $status = $request->status;
        abort_if($event->is_cancelled, 422, 'Cet événement est annulé.');
        abort_if($event->isOver(), 422, 'Cet événement est terminé.');

        $result = DB::transaction(function () use ($event, $me, $status) {
            $locked = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $guest = EventGuest::where('event_id', $locked->id)->where('user_id', $me->id)->lockForUpdate()->first();

            if ($status === 'going' && $locked->needsTicket() && ! $guest?->ticket_paid && $locked->user_id !== $me->id) {
                abort(422, 'Cet événement est payant : achetez votre billet pour confirmer votre participation.');
            }
            if ($status === 'interested' && $guest?->ticket_paid) {
                abort(422, 'Vous avez un billet : retirez-vous (remboursement possible) avant de passer en « intéressé ».');
            }
            if ($status === 'going' && $locked->ticket_quantity !== null && $guest?->status !== 'going') {
                $taken = EventGuest::where('event_id', $locked->id)->where('status', 'going')->count();
                abort_if($taken >= $locked->ticket_quantity, 422, 'Complet : il ne reste aucune place.');
            }
            if ($status === 'not_going' && $guest?->ticket_paid) {
                abort_if($locked->starts_at->lte(now()->addHours((int) config('monetization.event_refund_hours', 24))), 422, 'Le remboursement n\'est plus possible à moins de ' . config('monetization.event_refund_hours', 24) . ' h de l\'événement.');
                $this->tickets->refund($guest);
            }

            EventGuest::updateOrCreate(['event_id' => $locked->id, 'user_id' => $me->id], ['status' => $status]);
            $locked->recount();
            return $locked;
        });

        return response()->json(['status' => $status, 'counts' => ['going' => $result->going_count, 'interested' => $result->interested_count]]);
    }

    public function buyTicket(Event $event)
    {
        $me = Auth::user();
        abort_unless($me->can('view', $event), 404);
        $guest = $this->tickets->buy($event, $me);
        return response()->json(['ticket' => true, 'reference' => $guest->ticket_reference, 'counts' => ['going' => $event->fresh()->going_count]]);
    }

    /** Amis invitables : mes amis, pas déjà invités ni bloqués. */
    public function invitable(Request $request, Event $event)
    {
        $this->authorize('update', $event);
        $q = trim((string) $request->query('q', ''));
        $users = User::select('users.id', 'first_name', 'last_name', 'username', 'avatar')
            ->whereIn('users.id', User::friendIdsOf(Auth::id()))
            ->whereNotIn('users.id', EventGuest::select('user_id')->where('event_id', $event->id))
            ->whereNotIn('users.id', fn ($b) => $b->select('blocked_id')->from('user_blocks')->where('blocker_id', Auth::id()))
            ->whereNotIn('users.id', fn ($b) => $b->select('blocker_id')->from('user_blocks')->where('blocked_id', Auth::id()))
            ->where('is_active', true)->where('is_banned', false)
            ->when(strlen($q) >= 1, fn ($w) => $w->whereRaw("LOWER(CONCAT(first_name, ' ', last_name, ' ', username)) LIKE ?", ['%' . mb_strtolower($q) . '%']))
            ->orderBy('first_name')->limit(20)->get()
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->full_name, 'username' => $u->username, 'avatar_url' => $u->avatar_url]);
        return response()->json($users);
    }

    public function invite(Request $request, Event $event)
    {
        $this->authorize('update', $event);
        $data = $request->validate(['user_ids' => 'required|array|min:1|max:100', 'user_ids.*' => 'integer|exists:users,id']);
        abort_if($event->is_cancelled || $event->isOver(), 422, 'Cet événement n\'accepte plus d\'invitations.');
        $me = Auth::user();

        $allowed = User::whereIn('id', $data['user_ids'])->whereIn('id', User::friendIdsOf($me->id))
            ->where('is_active', true)->where('is_banned', false)->get()
            ->reject(fn ($u) => $u->isBlockedWith($me));
        $invited = 0;
        foreach ($allowed as $u) {
            $guest = EventGuest::firstOrCreate(['event_id' => $event->id, 'user_id' => $u->id], ['status' => 'invited', 'invited_by' => $me->id]);
            if ($guest->wasRecentlyCreated) { $u->notify(new EventInvited($event, $me)); $invited++; }
        }
        $event->recount();
        return response()->json(['invited' => $invited, 'skipped' => count($data['user_ids']) - $invited]);
    }

    public function guests(Request $request, Event $event)
    {
        $me = Auth::user();
        abort_unless($me->can('view', $event), 404);
        $request->validate(['status' => 'nullable|in:going,interested,invited,not_going']);
        $status = $request->query('status', 'going');
        // Seuls les organisateurs voient qui est invité ou indisponible
        abort_if(in_array($status, ['invited', 'not_going'], true) && ! $me->can('update', $event), 403);

        $rows = $event->guests()->where('status', $status)->whereNotIn('user_id', $this->hiddenUserIds($me))
            ->with('user:id,first_name,last_name,username,avatar')->latest()->paginate(30);
        return response()->json($rows->through(fn ($g) => [
            'id' => $g->user->id, 'name' => $g->user->full_name, 'username' => $g->user->username, 'avatar_url' => $g->user->avatar_url,
            'ticket_paid' => $me->can('update', $event) ? (bool) $g->ticket_paid : null,
        ]));
    }

    public function addCoOrganizer(Request $request, Event $event)
    {
        $this->authorize('manage', $event);
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id']);
        $target = User::findOrFail($data['user_id']);
        abort_if($target->id === $event->user_id, 422, 'C\'est déjà l\'organisateur.');
        abort_unless($target->is_active && ! $target->is_banned && ! $target->isBlockedWith(Auth::user()), 422, 'Ce compte n\'est pas disponible.');
        abort_if($event->is_cancelled || $event->isOver(), 422, 'Cet événement n\'est plus modifiable.');
        $co = EventCoOrganizer::firstOrCreate(['event_id' => $event->id, 'user_id' => $target->id]);
        if ($co->wasRecentlyCreated) $target->notify(new EventChanged($event, 'co_organizer'));
        return response()->json(['added' => true]);
    }

    public function removeCoOrganizer(Event $event, User $user)
    {
        // Un co-organisateur peut se retirer lui-même ; sinon seul l'organisateur retire
        abort_unless($user->id === Auth::id() || Auth::user()->can('manage', $event), 403);
        return response()->json(['removed' => (bool) EventCoOrganizer::where(['event_id' => $event->id, 'user_id' => $user->id])->delete()]);
    }

    public function ics(Event $event)
    {
        abort_unless(Auth::user()->can('view', $event), 404);
        return response(Ics::forEvent($event), 200, [
            'Content-Type'        => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . Str::slug($event->title) . '.ics"',
        ]);
    }

    public function destroy(Event $event)
    {
        $this->authorize('delete', $event);
        $refunds = [];
        DB::transaction(function () use ($event, &$refunds) {
            $refunds = $this->tickets->refundAll($event); // jamais de billet payé sans événement
            $event->update(['is_cancelled' => true, 'cancelled_at' => now()]);
            $event->delete();
        });
        $this->notifyGuests($event, 'cancelled', ['going', 'interested', 'invited'], $refunds);
        return response()->json(['deleted' => true]);
    }

    /** Notifie les invités concernés (jamais la personne qui agit). */
    private function notifyGuests(Event $event, string $kind, array $statuses, array $refunds = []): void
    {
        $event->guests()->whereIn('status', $statuses)->where('user_id', '!=', Auth::id())->with('user')->get()
            ->each(fn ($g) => $g->user?->notify(new EventChanged($event, $kind, $refunds[$g->user_id] ?? null)));
    }

    /** Comptes à ne pas montrer (bloqués dans un sens ou dans l'autre). */
    private function hiddenUserIds(User $me): array
    {
        return \App\Models\UserBlock::where('blocker_id', $me->id)->pluck('blocked_id')
            ->merge(\App\Models\UserBlock::where('blocked_id', $me->id)->pluck('blocker_id'))->unique()->values()->all();
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'evenement';
        $slug = $base; $i = 1;
        while (Event::withTrashed()->where('slug', $slug)->exists()) $slug = $base . '-' . $i++;
        return $slug;
    }
}
