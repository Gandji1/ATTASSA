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

        $upcomingBirthdays = User::whereIn('id', $friendIds)
            ->whereNotNull('birth_date')
            ->where(function ($q) {
                $q->whereRaw('DATE_FORMAT(birth_date, "%m-%d") > DATE_FORMAT(NOW(), "%m-%d")')
                  ->whereRaw('DATE_FORMAT(birth_date, "%m-%d") <= DATE_FORMAT(DATE_ADD(NOW(), INTERVAL 30 DAY), "%m-%d")');
            })
            ->orderByRaw('DATE_FORMAT(birth_date, "%m-%d")')
            ->limit(20)
            ->get();

        return view('birthdays.index', compact('todayBirthdays', 'upcomingBirthdays'));
    }
}
