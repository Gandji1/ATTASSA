<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Services\ModerationService;
use Illuminate\Http\Request;

class ModerationController extends Controller
{
    public function index(Request $request, ModerationService $moderation)
    {
        $reports = Report::with('reporter', 'reportable', 'reviewer')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status), fn ($q) => $q->where('status', 'pending'))
            ->when($request->filled('type'), fn ($q) => $q->whereLike('reportable_type', '%'.$request->type.'%'))
            ->when($request->filled('reason'), fn ($q) => $q->where('reason', $request->reason))
            ->orderBy('created_at', $request->input('status', 'pending') === 'pending' ? 'asc' : 'desc')
            ->paginate(30)->withQueryString();

        // Nombre de signalements en attente visant le même contenu (priorisation)
        $counts = Report::where('status', 'pending')->whereIn('reportable_id', $reports->pluck('reportable_id'))
            ->selectRaw('reportable_type, reportable_id, count(*) as n')->groupBy('reportable_type', 'reportable_id')->get()
            ->mapWithKeys(fn ($r) => [$r->reportable_type.'#'.$r->reportable_id => $r->n]);

        return view('admin.moderation.index', ['reports' => $reports, 'moderation' => $moderation, 'counts' => $counts, 'reasons' => Report::REASONS]);
    }

    public function resolve(Request $request, Report $report, ModerationService $moderation)
    {
        $data = $request->validate([
            'action' => 'required|in:dismiss,warn,restrict,remove,suspend',
            'note'   => 'nullable|string|max:1000',
            'days'   => 'nullable|integer|min:0|max:3650',
        ]);
        $report = $moderation->resolve($report, $request->user(), $data['action'], $data['note'] ?? null, $data['days'] ?? null);
        return response()->json(['resolved' => true, 'status' => $report->status, 'action' => $report->action_taken]);
    }
}
