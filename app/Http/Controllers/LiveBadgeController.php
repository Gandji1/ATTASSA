<?php
namespace App\Http\Controllers;

use App\Models\Wallet;

use App\Models\Live;
use App\Models\LiveBadge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LiveBadgeController extends Controller
{
    /** Types de badges avec leurs prix */
    private array $badges = [
        'heart'    => ['label'=>'Cœur',    'emoji'=>'❤️',  'price'=>100],
        'star'     => ['label'=>'Étoile',  'emoji'=>'⭐',  'price'=>250],
        'diamond'  => ['label'=>'Diamant', 'emoji'=>'💎',  'price'=>500],
        'crown'    => ['label'=>'Couronne','emoji'=>'👑',  'price'=>1000],
        'rocket'   => ['label'=>'Fusée',   'emoji'=>'🚀',  'price'=>2000],
    ];

    public function catalog()
    {
        return response()->json($this->badges);
    }

    public function buy(Request $request, Live $live)
    {
        $request->validate([
            'badge_type' => 'required|in:heart,star,diamond,crown,rocket',
            'quantity'   => 'integer|min:1|max:10',
        ]);

        $sender   = Auth::user();
        $wallet   = $sender->wallet;
        $qty      = $request->quantity ?? 1;
        $badge    = $this->badges[$request->badge_type];
        $total    = $badge['price'] * $qty;

        abort_if(!$wallet || $wallet->balance < $total, 400, 'Solde insuffisant.');

        $creatorShare = $total * (float) config('monetization.badge_creator_share');
        Wallet::transfer($wallet, Wallet::forUser($live->user), $total, $creatorShare,
            "Badge {$badge['label']} × {$qty} pour live #{$live->id}", "Badge reçu pendant live #{$live->id}", 'BADGE-'.Str::upper(Str::random(8)));

        $lb = LiveBadge::create([
            'live_id'    => $live->id,
            'sender_id'  => $sender->id,
            'receiver_id'=> $live->user_id,
            'badge_type' => $request->badge_type,
            'amount'     => $total,
            'currency'   => 'XOF',
        ]);


        // Diffuser en temps réel
        // Corrige : l'evenement attend (Live, User, string), pas (int, string, string).
        // L'ancien appel levait une TypeError APRES le debit du portefeuille :
        // l'argent etait preleve et l'utilisateur recevait une erreur 500.
        broadcast(new \App\Events\LiveReactionEvent($live, $sender, 'badge'))->toOthers();

        return response()->json([
            'success'     => true,
            'badge'       => $badge,
            'balance'     => $wallet->fresh()->balance,
        ]);
    }
}
