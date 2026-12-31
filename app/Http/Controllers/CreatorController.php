<?php
namespace App\Http\Controllers;

use App\Models\CreatorProgram;
use App\Models\Star;
use App\Models\Tip;
use App\Models\Comment;
use App\Models\CreatorEarning;
use App\Models\MediaWatchStat;
use App\Models\Reaction;
use App\Models\WalletTransaction;
use App\Models\Post;
use App\Models\Reel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CreatorController extends Controller
{
    /**
     * Studio créateur, ouvert à tous les membres : statistiques, publications, argent réellement reçu et, pour qui
     * n'est pas encore dans le programme, ce qu'il reste à atteindre. Lecture seule : rien ici ne déplace d'argent.
     */
    public function dashboard()
    {
        $user    = Auth::user();
        $program = $user->creatorProgram;
        $wallet  = $user->wallet;
        $gains   = app(\App\Services\CreatorEarningsService::class);

        // Cadeaux, pourboires et étoiles : ce qui est arrivé sur le portefeuille, part d'Attasa déjà retirée
        $recu = fn (string $prefixe) => (float) WalletTransaction::where('wallet_id', $wallet?->id ?? 0)
            ->where('type', 'credit')->where('reference', 'like', $prefixe.'-%-CR')->sum('amount');
        $parSource = CreatorEarning::where('user_id', $user->id)->selectRaw('source, SUM(amount) total')->groupBy('source')->pluck('total', 'source');
        $earnings = [
            'badges'    => $recu('BADGE'),
            'tips'      => $recu('TIP'),
            'stars'     => $recu('STAR'),
            'reels'     => (float) ($parSource['reels'] ?? 0),
            'watch'     => (float) ($parSource['watch'] ?? 0),
            'followers' => (float) ($parSource['followers'] ?? 0),
        ];

        $balance = $wallet?->partArgent() ?? 0;   // les gains sont versés sur le portefeuille ; la dotation est comptée à part
        $maDotation = $wallet?->partDotation() ?? 0;
        $recuDotation = (float) WalletTransaction::where('wallet_id', $wallet?->id ?? 0)->where('type', 'credit')
            ->where(fn ($q) => $q->where('reference', 'like', 'BADGE-%-CR')->orWhere('reference', 'like', 'TIP-%-CR')->orWhere('reference', 'like', 'STAR-%-CR'))
            ->sum('dotation_amount');
        $pin_defined = (bool) $wallet?->pin_hash;
        $methods = $user->paymentMethods()->whereIn('type', ['mobile_money', 'bank', 'paypal'])->get();

        // Temps réellement regardé / écouté, et où en est la rémunération par abonné
        $temps     = app(\App\Services\WatchTimeService::class)->totals($user->id);
        $followers = $user->followers()->count();
        $abonnes   = $gains->followerProgress($user->id, $followers);

        $mesPosts = Post::where('user_id', $user->id)->select('id');
        $stats = [
            'video_views'     => $temps['video_views'],
            'audio_views'     => $temps['audio_views'],
            'followers'       => $followers,
            'video_minutes'   => $temps['video_minutes'],
            'audio_minutes'   => $temps['audio_minutes'],
            'likes'           => Reaction::where('reactable_type', Post::class)->whereIn('reactable_id', $mesPosts)->count(),
            'comments'        => Comment::whereIn('post_id', $mesPosts)->where('user_id', '!=', $user->id)->count(),
            'videos'          => $temps['videos'],
            'audios'          => $temps['audios'],
            'engagement_rate' => $this->calculateEngagementRate($user, $followers),
            'stars_received'  => (int) Star::where('receiver_id', $user->id)->sum('amount'),
        ];

        $criteres = [
            ['libelle' => __('Abonnés'), 'valeur' => $followers, 'seuil' => (int) config('monetization.creator.min_followers')],
            ['libelle' => __('Vues des vidéos publiées ces 60 derniers jours'), 'valeur' => $gains->recentViews($user->id), 'seuil' => (int) config('monetization.creator.min_views_60_days')],
        ];

        // Mes vidéos et mes audios, du plus récent au plus ancien
        $contenus = Post::where('user_id', $user->id)
            ->whereHas('media', fn ($m) => $m->whereIn('type', ['video', 'audio']))
            ->with('media')->withCount(['reactions', 'allComments'])->latest()->paginate(8)->fragment('publications');
        $ids = $contenus->getCollection()->pluck('id');
        $vuesReels = Reel::whereIn('post_id', $ids)->pluck('views_count', 'post_id');
        $secondes  = MediaWatchStat::whereIn('post_id', $ids)->selectRaw('post_id, SUM(seconds) s')->groupBy('post_id')->pluck('s', 'post_id');

        // Les derniers versements reçus au titre du contenu (vues, abonnés, cadeaux, pourboires, étoiles)
        $historique = WalletTransaction::where('wallet_id', $wallet?->id ?? 0)->where('type', 'credit')
            ->where(fn ($q) => $q->where('reference', 'like', 'CREATOR-%')->orWhere('reference', 'like', 'BADGE-%-CR')
                ->orWhere('reference', 'like', 'TIP-%-CR')->orWhere('reference', 'like', 'STAR-%-CR'))
            ->latest('id')->limit(10)->get();

        $suiviDotation = app(\App\Services\Dotation::class)->etat($user);

        return view('creator.dashboard', compact('suiviDotation', 'maDotation', 'recuDotation', 'program', 'earnings', 'balance', 'stats', 'pin_defined', 'methods', 'abonnes', 'criteres', 'contenus', 'vuesReels', 'secondes', 'historique'));
    }

    public function apply()
    {
        $user = Auth::user();
        abort_if($user->creatorProgram, 400, 'Déjà inscrit au programme.');

        $service   = app(\App\Services\CreatorEarningsService::class);
        $followers = $user->followers()->count();
        $elig      = $service->eligibility($user->id, $followers);
        $status    = ($elig['followers'] && $elig['views_60days']) ? 'active' : 'pending';
        $vues      = $service->currentViews($user->id);   // seules les vues futures seront rémunérées

        $program = CreatorProgram::create([
            'user_id'          => $user->id,
            'status'           => $status,
            'eligibility_met'  => $elig,
            'approved_at'      => $status === 'active' ? now() : null,
            'total_earnings'   => 0,
            'reel_views_paid'  => $vues['reels'],
            'watch_views_paid' => $vues['watch'],
        ]);

        return response()->json(['status' => $program->status]);
    }

    /** Demande de versement des gains d'abonnés : l'administration la valide avant tout crédit. */
    public function followerPayout(\App\Services\FollowerPayoutService $payouts)
    {
        $demande = $payouts->request(Auth::user());

        return response()->json(['success' => true, 'amount' => (float) $demande->amount], 201);
    }

    /** Les revenus créateur sont versés sur le portefeuille ; le retrait se demande depuis celui-ci. */
    public function withdraw(Request $request, \App\Services\WithdrawalService $withdrawals)
    {
        $data = $request->validate([
            'amount'            => 'required|numeric|min:'.config('monetization.withdrawal.min'),
            'payment_method_id' => 'required|integer',
            'pin'               => 'required|string',
        ]);

        $user    = Auth::user();
        $program = $user->creatorProgram;
        abort_unless($program && $program->status === 'active', 403, 'Programme créateur requis.');

        $wallet = $user->wallet;
        abort_unless($wallet, 422, 'Définissez d\'abord votre code PIN.');
        $wallet->verifyPin($data['pin']);

        $retrait = $withdrawals->request($user, (float) $data['amount'], $user->paymentMethods()->findOrFail($data['payment_method_id']));

        return response()->json(['success' => true, 'reference' => $retrait->reference, 'remaining' => $wallet->fresh()->balance], 201);
    }

    private function calculateEngagementRate($user, int $followers): float
    {
        $recentPosts = Post::where('user_id', $user->id)->where('created_at', '>=', now()->subDays(30))->withCount(['reactions', 'allComments'])->get();
        if ($recentPosts->isEmpty()) return 0;
        $total = $recentPosts->sum(fn ($p) => $p->reactions_count + $p->all_comments_count);
        return round(($total / ($recentPosts->count() * max(1, $followers))) * 100, 2);
    }
}
