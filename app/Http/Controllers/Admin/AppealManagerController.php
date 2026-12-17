<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appeal;
use App\Services\ModerationService;
use Illuminate\Http\Request;

class AppealManagerController extends Controller
{
    public function index(Request $request)
    {
        $status = in_array($request->status, array_keys(Appeal::STATUSES), true) ? $request->status : 'pending';
        $appeals = Appeal::where('status', $status)->with('user', 'report', 'reviewer')->oldest()->paginate(30)->withQueryString();
        return view('admin.appeals.index', ['appeals' => $appeals, 'status' => $status, 'service' => app(ModerationService::class)]);
    }

    public function decide(Request $request, Appeal $appeal, ModerationService $moderation)
    {
        $data = $request->validate([
            'decision' => 'required|in:accept,reject',
            'response' => 'required_if:decision,reject|nullable|string|min:5|max:1000',
        ]);
        $appeal = $moderation->decideAppeal($appeal, $request->user(), $data['decision'], $data['response'] ?? null);
        return response()->json(['status' => $appeal->status]);
    }
}
