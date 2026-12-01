<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AppealController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'type'        => 'required|in:ban,content_removal,account_restriction',
            'reason'      => 'required|string|max:2000',
            'evidence'    => 'nullable|string|max:2000',
        ]);

        // Créer le ticket de recours (stocké comme ActivityLog ou table dédiée)
        \App\Models\ActivityLog::create([
            'user_id'  => Auth::id(),
            'action'   => 'appeal_submitted',
            'metadata' => [
                'type'     => $request->type,
                'reason'   => $request->reason,
                'evidence' => $request->evidence,
                'status'   => 'pending',
            ],
        ]);

        return response()->json(['success' => true, 'message' => 'Votre recours a été soumis. Nous y répondrons dans les 3 jours ouvrables.']);
    }

    public function index()
    {
        return view('appeals.index', [
            'appeals' => \App\Models\ActivityLog::where('user_id', Auth::id())
                ->where('action', 'appeal_submitted')
                ->latest()
                ->paginate(10),
        ]);
    }
}
