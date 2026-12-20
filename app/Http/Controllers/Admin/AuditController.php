<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\AuditLabels;
use Illuminate\Http\Request;

/** Journal d'audit : toutes les actions d'administration, avec auteur, cible et adresse IP. */
class AuditController extends Controller
{
    private function query(Request $request)
    {
        return ActivityLog::where('action', 'like', 'admin\\_%')->with(['user', 'loggable'])
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'admin_'.preg_replace('/[^a-z_]/', '', $request->action)))
            ->when($request->filled('actor'), fn ($q) => $q->where('user_id', (int) $request->actor))
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = trim((string) $request->q);
                $q->where(fn ($w) => $w->whereIn('user_id', User::query()->select('id')
                        ->where(fn ($u) => $u->whereLike('first_name', "%$t%")->orWhereLike('last_name', "%$t%")->orWhereLike('username', "%$t%")->orWhereLike('email', "%$t%")))
                    ->orWhere('ip_address', $t));
            })
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $request->date('to')->endOfDay()))
            ->latest('id');
    }

    public function index(Request $request)
    {
        if ($request->query('export') === 'csv') return $this->export($request);
        $logs = $this->query($request)->paginate(50)->withQueryString();
        $actions = ActivityLog::where('action', 'like', 'admin\\_%')->distinct()->orderBy('action')->pluck('action');
        return view('admin.audit.index', compact('logs', 'actions'));
    }

    /** Export CSV (5 000 lignes au plus, mêmes filtres) ; l'export lui-même est journalisé. */
    private function export(Request $request)
    {
        $rows = $this->query($request)->limit(5000)->get();
        \App\Support\Audit::log('audit_export', null, ['lignes' => $rows->count()]);
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");                                   // UTF-8 pour Excel
            fputcsv($out, ['Date', 'Acteur', 'Action', 'Code', 'Cible', 'Détails', 'IP'], ';');
            foreach ($rows as $l) {
                $cell = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v;   // pas d'injection de formule
                fputcsv($out, [$l->created_at->format('Y-m-d H:i:s'), $cell(trim(($l->user?->full_name ?? '').' #'.$l->user_id)), AuditLabels::action($l->action), substr($l->action, 6),
                    $l->loggable_type ? class_basename($l->loggable_type).' #'.$l->loggable_id : '', $cell(implode(' | ', AuditLabels::details($l))), $l->ip_address], ';');
            }
            fclose($out);
        }, 'journal-audit-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
