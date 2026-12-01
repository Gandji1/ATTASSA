<?php
namespace App\Http\Controllers;

use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PollController extends Controller
{
    public function vote(Request $request, Poll $poll)
    {
        $request->validate(['option_id' => 'required|exists:poll_options,id']);

        abort_if($poll->isExpired(), 400, 'Ce sondage est terminé.');

        $option = PollOption::where('id', $request->option_id)->where('poll_id', $poll->id)->firstOrFail();

        $existing = PollVote::where('poll_id', $poll->id)->where('user_id', Auth::id())->first();
        if ($existing && !$poll->allow_multiple) {
            return response()->json(['message' => 'Déjà voté.'], 400);
        }

        PollVote::firstOrCreate([
            'poll_id'        => $poll->id,
            'poll_option_id' => $option->id,
            'user_id'        => Auth::id(),
        ]);
        $option->increment('votes_count');

        return response()->json([
            'options'  => $poll->options()->get(['id','text','votes_count'])->toArray(),
            'my_vote'  => $option->id,
            'total'    => $poll->votes()->count(),
        ]);
    }

    public function results(Poll $poll)
    {
        $total   = $poll->votes()->count();
        $options = $poll->options()->withCount('votes')->get()->map(fn($o) => [
            'id'          => $o->id,
            'text'        => $o->text,
            'votes_count' => $o->votes_count,
            'percentage'  => $total ? round($o->votes_count / $total * 100) : 0,
        ]);
        return response()->json(['options' => $options, 'total' => $total]);
    }
}
