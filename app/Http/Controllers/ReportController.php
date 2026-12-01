<?php
namespace App\Http\Controllers;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReportController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'reportable_type' => 'required|in:App\\Models\\Post,App\\Models\\Comment,App\\Models\\User,App\\Models\\Page,App\\Models\\Group,App\\Models\\Event,App\\Models\\MarketplaceListing,App\\Models\\Message',
            'reportable_id'   => 'required|integer',
            'reason'          => 'required|in:spam,nudity,violence,hate_speech,false_information,scam,harassment,suicide,other',
            'description'     => 'nullable|string|max:1000',
        ]);

        // Vérifier doublon
        $existing = Report::where([
            'reporter_id'      => Auth::id(),
            'reportable_type'  => $validated['reportable_type'],
            'reportable_id'    => $validated['reportable_id'],
        ])->whereDate('created_at', today())->first();

        if ($existing) {
            return response()->json(['message' => 'Déjà signalé aujourd\'hui.'], 400);
        }

        $report = Report::create([
            ...$validated,
            'reporter_id' => Auth::id(),
            'status'      => 'pending',
        ]);

        return response()->json(['success' => true, 'report_id' => $report->id], 201);
    }

    public function mySentReports()
    {
        $reports = Report::where('reporter_id', Auth::id())
            ->with('reportable')
            ->latest()
            ->paginate(20);
        return response()->json($reports);
    }
}
