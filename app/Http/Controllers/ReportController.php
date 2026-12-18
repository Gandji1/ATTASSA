<?php
namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Event;
use App\Models\Group;
use App\Models\MarketplaceListing;
use App\Models\Message;
use App\Models\Page;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReportController extends Controller
{
    private const TYPES = [
        Post::class, Comment::class, User::class, Page::class, Group::class,
        Event::class, MarketplaceListing::class, Message::class, \App\Models\Job::class, \App\Models\Live::class,
    ];

    public function store(Request $request)
    {
        $validated = $request->validate([
            'reportable_type' => ['required', 'in:'.implode(',', self::TYPES)],
            'reportable_id'   => 'required|integer|min:1',
            'reason'          => 'required|in:spam,nudity,violence,hate_speech,false_information,scam,harassment,suicide,other',
            'description'     => 'nullable|string|max:1000',
        ]);

        // L'objet signalé doit exister (sinon la file de modération se remplit de références mortes)
        $target = $validated['reportable_type']::find($validated['reportable_id']);
        abort_if(! $target, 404, 'Contenu introuvable.');

        // On ne se signale pas soi-même, ni son propre contenu
        $ownerId = match (true) {
            $target instanceof User => $target->id,
            isset($target->user_id) => $target->user_id,
            isset($target->sender_id) => $target->sender_id,
            isset($target->creator_id) => $target->creator_id,
            default => null,
        };
        abort_if($ownerId !== null && $ownerId === Auth::id(), 422, 'Vous ne pouvez pas signaler votre propre contenu.');

        // Un message privé ne peut être signalé que par un participant de la conversation
        if ($target instanceof Message) {
            abort_unless($target->conversation?->participants()->wherePivot('user_id', Auth::id())->exists(), 403);
        }

        $existing = Report::where([
            'reporter_id'      => Auth::id(),
            'reportable_type'  => $validated['reportable_type'],
            'reportable_id'    => $validated['reportable_id'],
        ])->whereDate('created_at', today())->exists();

        if ($existing) {
            return response()->json(['message' => 'Déjà signalé aujourd\'hui.'], 409);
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
