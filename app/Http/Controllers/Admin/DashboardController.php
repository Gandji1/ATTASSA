<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Post;
use App\Models\Report;
use App\Models\AdCampaign;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index() {
        return view('admin.dashboard', [
            'stats' => [
                'users_total'     => User::count(),
                'users_today'     => User::whereDate('created_at',today())->count(),
                'users_active'    => User::where('last_seen_at','>=',now()->subDays(7))->count(),
                'posts_total'     => Post::count(),
                'posts_today'     => Post::whereDate('created_at',today())->count(),
                'reports_pending' => Report::where('status','pending')->count(),
                'revenue_month'   => auth()->user()->hasRole(['super-admin','admin']) ? WalletTransaction::where('type','credit')->whereMonth('created_at',now()->month)->sum('amount') : null,
                'campaigns_active'=> AdCampaign::where('status','active')->count(),
                'appeals_pending' => \App\Models\Appeal::where('status','pending')->count(),
                'verifications_pending' => \App\Models\VerificationRequest::where('status','pending')->count(),
            ],
            'recent_users'   => User::latest()->limit(8)->get(),
            'recent_reports' => Report::where('status','pending')->with('reporter','reportable')->latest()->limit(10)->get(),
        ]);
    }
}
