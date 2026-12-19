<?php
namespace App\Http\Controllers;

use App\Models\Appeal;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Recours contre une sanction : membre connecté (contenu retiré, avertissement) ou membre suspendu (formulaire public, mot de passe exigé). */
class AppealController extends Controller
{
    public function index(Request $request)
    {
        $me = Auth::user();
        // Décisions contestables : contenus retirés / suspensions issus d'un signalement, dans le délai de recours
        $contestable = Report::whereIn('action_taken', ['remove', 'suspend', 'warn'])
            ->where('reviewed_at', '>=', now()->subDays(config('moderation.appeal_window_days')))
            ->whereNotIn('id', Appeal::where('user_id', $me->id)->whereNotNull('report_id')->select('report_id'))
            ->get()->filter(fn ($r) => app(\App\Services\ModerationService::class)->ownerOf($r)?->id === $me->id)->values();

        return view('appeals.index', [
            'appeals' => Appeal::where('user_id', $me->id)->with('report')->latest()->paginate(10),
            'contestable' => $contestable,
            'warnings' => $me->warnings()->latest()->limit(10)->get(),
            'selectedReport' => $request->integer('report') ?: null,
        ]);
    }

    /** Recours d'un membre connecté. */
    public function store(Request $request)
    {
        $me = Auth::user();
        $data = $request->validate([
            'type'      => 'required|in:content_removal,account_restriction',
            'report_id' => 'nullable|integer|exists:reports,id',
            'reason'    => 'required|string|min:10|max:2000',
            'evidence'  => 'nullable|string|max:2000',
        ]);

        $report = null;
        if (!empty($data['report_id'])) {
            $report = Report::findOrFail($data['report_id']);
            $owner = app(\App\Services\ModerationService::class)->ownerOf($report);
            abort_unless($owner && $owner->id === $me->id && in_array($report->action_taken, ['remove', 'suspend', 'warn'], true), 403, 'Cette décision ne vous concerne pas.');
            abort_if($report->reviewed_at && $report->reviewed_at->lt(now()->subDays(config('moderation.appeal_window_days'))), 422, 'Le délai de recours est dépassé.');
            abort_if(Appeal::where('user_id', $me->id)->where('report_id', $report->id)->exists(), 422, 'Un recours existe déjà pour cette décision.');
        } elseif ($data['type'] === 'content_removal') {
            throw ValidationException::withMessages(['report_id' => 'Choisissez la décision à contester.']);
        } else {
            abort_unless($me->warnings()->exists(), 422, 'Aucune sanction à contester.');
        }
        abort_if(Appeal::where('user_id', $me->id)->where('type', $data['type'])->where('status', 'pending')->whereNull('report_id')->exists() && !$report,
            422, 'Vous avez déjà un recours en attente.');

        $appeal = Appeal::create($data + ['user_id' => $me->id]);
        return response()->json(['success' => true, 'id' => $appeal->id, 'message' => 'Votre recours a été soumis. Nous y répondrons dans les 3 jours ouvrables.'], 201);
    }

    public function guestForm()
    {
        return view('appeals.guest');
    }

    /**
     * Recours d'un membre suspendu : il ne peut pas se connecter, il s'authentifie donc dans le formulaire.
     * Réponse volontairement identique pour un e-mail inconnu ou un mot de passe faux.
     */
    public function guestStore(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
            'reason'   => 'required|string|min:10|max:2000',
            'evidence' => 'nullable|string|max:2000',
        ]);
        $user = User::where('email', $data['email'])->first();
        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Identifiants invalides.']);
        }
        if (!$user->is_banned) {
            throw ValidationException::withMessages(['email' => 'Ce compte n\'est pas suspendu : connectez-vous normalement.']);
        }
        if (Appeal::where('user_id', $user->id)->where('type', 'ban')->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['reason' => 'Vous avez déjà un recours en attente.']);
        }
        Appeal::create(['user_id' => $user->id, 'type' => 'ban', 'reason' => $data['reason'], 'evidence' => $data['evidence'] ?? null]);
        return $request->expectsJson()
            ? response()->json(['success' => true], 201)
            : redirect()->route('auth.login')->with('status', 'Votre recours a été transmis. Vous recevrez la réponse par e-mail.');
    }
}
