<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Report;
use App\Services\AdminStats;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, AdminStats $stats) {
        $days = in_array((int) $request->query('days'), [7, 30, 90], true) ? (int) $request->query('days') : 30;
        $money = auth()->user()->hasRole(['super-admin', 'admin']);
        return view('admin.dashboard', [
            'stats'          => $stats->build($days, $money),
            'recent_users'   => User::latest()->limit(8)->get(),
            'recent_reports' => Report::where('status','pending')->with('reporter','reportable')->latest()->limit(10)->get(),
        ]);
    }
}
