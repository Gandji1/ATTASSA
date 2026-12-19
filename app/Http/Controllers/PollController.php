<?php
namespace App\Http\Controllers;

use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PollController extends Controller
{
    /**
     * Voter. Sondage à choix unique : un seul vote, définitif. Choix multiples : toucher une option la
     * coche ou la décoche. Le décompte est recalculé depuis les votes (jamais « +1 » à l'aveugle).
     */
    public function vote(Request $request, Poll $poll)
    {
        $request->validate(['option_id' => 'required|integer']);
        $this->authorizeView($poll);
        abort_if($poll->isExpired(), 422, 'Ce sondage est terminé.');

        $option = PollOption::where('id', $request->option_id)->where('poll_id', $poll->id)->first();
        abort_unless($option, 422, 'Option inconnue pour ce sondage.');

        DB::transaction(function () use ($poll, $option) {
            // Verrou sur le sondage : deux votes simultanés du même membre ne passent pas tous les deux
            Poll::whereKey($poll->id)->lockForUpdate()->first();
            $mine = PollVote::where('poll_id', $poll->id)->where('user_id', Auth::id())->get();

            if (! $poll->multiple_choice) {
                abort_if($mine->isNotEmpty(), 409, 'Vous avez déjà voté.');
                PollVote::create(['poll_id' => $poll->id, 'poll_option_id' => $option->id, 'user_id' => Auth::id()]);
            } else {
                $existing = $mine->firstWhere('poll_option_id', $option->id);
                $existing ? $existing->delete() : PollVote::create(['poll_id' => $poll->id, 'poll_option_id' => $option->id, 'user_id' => Auth::id()]);
            }
            foreach ($poll->options as $o) {
                $o->update(['votes_count' => PollVote::where('poll_option_id', $o->id)->count()]);
            }
        });

        return response()->json($this->payload($poll->fresh('options')));
    }

    public function results(Poll $poll)
    {
        $this->authorizeView($poll);
        return response()->json($this->payload($poll->load('options')));
    }

    /** Seuls ceux qui peuvent voir la publication peuvent voir ou voter à son sondage. */
    private function authorizeView(Poll $poll): void
    {
        abort_unless(Post::visibleTo(Auth::user())->whereKey($poll->post_id)->exists(), 404);
    }

    private function payload(Poll $poll): array
    {
        $options = $poll->options()->get(['id', 'text', 'votes_count']);
        $total   = $options->sum('votes_count');
        return [
            'options'  => $options->map(fn ($o) => ['id' => $o->id, 'text' => $o->text, 'votes_count' => (int) $o->votes_count, 'percentage' => $total ? (int) round($o->votes_count / $total * 100) : 0])->all(),
            'my_votes' => PollVote::where('poll_id', $poll->id)->where('user_id', Auth::id())->pluck('poll_option_id')->all(),
            'total'    => $total,
            'voters'   => PollVote::where('poll_id', $poll->id)->distinct()->count('user_id'),
            'multiple' => (bool) $poll->multiple_choice,
        ];
    }
}
