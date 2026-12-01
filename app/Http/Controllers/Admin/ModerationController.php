<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Http\Request;

class ModerationController extends Controller
{
    public function index(Request $request) {
        $query = Report::with('reporter','reportable')->latest();
        if ($request->filled('status')) $query->where('status',$request->status);
        if ($request->filled('type'))   $query->where('reportable_type','like','%'.$request->type.'%');
        return view('admin.moderation.index', ['reports'=>$query->paginate(30)]);
    }

    public function resolve(Request $request, Report $report) {
        $request->validate(['action'=>'required|in:dismiss,warn,remove','note'=>'nullable|string|max:1000']);
        $report->update(['status'=>$request->action === 'dismiss' ? 'dismissed':'resolved','reviewed_by'=>auth()->id(),'admin_note'=>$request->note,'reviewed_at'=>now()]);
        if ($request->action === 'remove' && method_exists($report->reportable, 'delete')) {
            $report->reportable?->delete();
        }
        if ($request->action === 'warn') {
            $target = $report->reportable?->user ?? $report->reportable;
            if ($target instanceof \App\Models\User) {
                $target->warnings()->create(['issued_by'=>auth()->id(),'reason'=>"Signalement : {$report->reason}"]);
            }
        }
        return response()->json(['resolved'=>true]);
    }
}
