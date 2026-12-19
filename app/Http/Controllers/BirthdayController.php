<?php
namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Models\BirthdayWish;
use App\Models\Conversation;
use App\Models\User;
use App\Notifications\BirthdayWishReceived;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BirthdayController extends Controller
{
    public function index()
    {
        $me        = Auth::user();
        $friendIds = $me->friends()->pluck('users.id');
        $visible   = fn ($q) => $q->where('is_active', true)->where('is_banned', false);

        $todayBirthdays = User::whereIn('id', $friendIds)->where($visible)->birthdayOn(now())->get();

        // Calcul en PHP : DATE_FORMAT/DATE_ADD n'existent pas sous PostgreSQL,
        // et la comparaison mois-jour doit gérer le passage d'une année à l'autre.
        $today = now()->startOfDay();
        $upcomingBirthdays = User::whereIn('id', $friendIds)->where($visible)
            ->whereNotNull('birth_date')
            ->get()
            ->map(function (User $u) use ($today) {
                $birth = \Carbon\Carbon::parse($u->birth_date);
                $next  = $birth->copy()->year($today->year);
                if ($next->lt($today)) $next->addYear();
                $u->days_until_birthday = (int) $today->diffInDays($next);
                return $u;
            })
            ->filter(fn (User $u) => $u->days_until_birthday > 0 && $u->days_until_birthday <= 30)
            ->sortBy('days_until_birthday')
            ->take(20)
            ->values();

        return view('birthdays.index', [
            'todayBirthdays'    => $todayBirthdays,
            'upcomingBirthdays' => $upcomingBirthdays,
            'wishedIds'         => BirthdayWish::where('sender_id', $me->id)->where('year', now()->year)->pluck('recipient_id')->all(),
            'isMyBirthday'      => $me->isBirthdayOn(now()),
            'myWishes'          => $me->isBirthdayOn(now())
                ? BirthdayWish::with('sender')->where('recipient_id', $me->id)->where('year', now()->year)->latest()->get()
                : collect(),
        ]);
    }

    /** Souhaiter un bon anniversaire à un ami : message privé, une fois par ami et par an. */
    public function wish(Request $request, User $user)
    {
        $me = Auth::user();
        $data = $request->validate(['message' => 'nullable|string|max:500']);

        abort_if($user->id === $me->id, 422, 'Vous ne pouvez pas vous souhaiter votre propre anniversaire.');
        abort_if($me->isBlockedWith($user), 403, 'Action impossible.');
        abort_unless($me->friends()->where('users.id', $user->id)->exists(), 403, 'Seuls vos amis peuvent recevoir vos vœux ici.');
        abort_unless($user->is_active && ! $user->is_banned && $user->isBirthdayOn(now()), 422, 'Ce n\'est pas son anniversaire aujourd\'hui.');

        $text = trim((string) ($data['message'] ?? '')) ?: "Joyeux anniversaire {$user->first_name} ! 🎂🎉 Que cette nouvelle année t'apporte plein de bonheur et de succès !";
        $year = (int) now()->year;

        $conv = DB::transaction(function () use ($me, $user, $text, $year) {
            // La contrainte unique (expéditeur, destinataire, année) tranche aussi deux envois simultanés
            $wish = BirthdayWish::firstOrCreate(['sender_id' => $me->id, 'recipient_id' => $user->id, 'year' => $year], ['message' => $text, 'channel' => 'message']);
            abort_unless($wish->wasRecentlyCreated, 422, 'Vous lui avez déjà souhaité son anniversaire cette année.');

            $conv    = Conversation::privateBetween($me, $user);
            $message = $conv->messages()->create(['sender_id' => $me->id, 'type' => 'text', 'content' => $text, 'sent_at' => now()]);
            broadcast(new MessageSent($message->load('sender')))->toOthers();
            return $conv;
        });

        $user->notify(new BirthdayWishReceived($me, $conv->id));

        return response()->json(['success' => true, 'conversation_id' => $conv->id]);
    }
}
