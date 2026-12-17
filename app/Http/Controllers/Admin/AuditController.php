<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;

/** Journal d'audit : toutes les actions d'administration, avec auteur, cible et adresse IP. */
class AuditController extends Controller
{
    public function index(Request $request)
    {
        $logs = ActivityLog::where('action', 'like', 'admin\\_%')->with('user')
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'admin_'.preg_replace('/[^a-z_]/', '', $request->action)))
            ->when($request->filled('actor'), fn ($q) => $q->where('user_id', (int) $request->actor))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $request->date('to')->endOfDay()))
            ->latest('id')->paginate(50)->withQueryString();
        $actions = ActivityLog::where('action', 'like', 'admin\\_%')->distinct()->orderBy('action')->pluck('action');
        return view('admin.audit.index', compact('logs', 'actions'));
    }
}
