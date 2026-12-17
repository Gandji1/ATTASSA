<?php
namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

class BirthdayController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $friendIds = $user->friends()->pluck('users.id');

        $todayBirthdays = User::whereIn('id', $friendIds)
            ->whereNotNull('birth_date')
            ->whereMonth('birth_date', now()->month)
            ->whereDay('birth_date', now()->day)
            ->get();

        // Calcul en PHP : DATE_FORMAT/DATE_ADD n'existent pas sous PostgreSQL,
        // et la comparaison mois-jour doit gérer le passage d'une année à l'autre.
        $today = now()->startOfDay();
        $upcomingBirthdays = User::whereIn('id', $friendIds)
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

        return view('birthdays.index', compact('todayBirthdays', 'upcomingBirthdays'));
    }
}
