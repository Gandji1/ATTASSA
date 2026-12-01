<?php
namespace App\Http\Controllers;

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

        $wallet->debit($total, "Badge {$badge['label']} × {$qty} pour live #{$live->id}", 'BADGE-'.Str::upper(Str::random(8)));

        $lb = LiveBadge::create([
            'live_id'    => $live->id,
            'sender_id'  => $sender->id,
            'receiver_id'=> $live->user_id,
            'badge_type' => $request->badge_type,
            'amount'     => $total,
            'currency'   => 'XOF',
        ]);

        // Créditer le créateur (80% après commission)
        $creatorShare = $total * 0.80;
        $receiver = $live->user;
        if ($receiver->wallet) {
            $receiver->wallet->credit($creatorShare, "Badge reçu pendant live #{$live->id}", 'BADGE-CR-'.Str::upper(Str::random(8)));
        }

        // Diffuser en temps réel
        broadcast(new \App\Events\LiveReactionEvent($live->id, 'badge', $badge['emoji']))->toOthers();

        return response()->json([
            'success'     => true,
            'badge'       => $badge,
            'balance'     => $wallet->fresh()->balance,
        ]);
    }
}
