<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Demande du badge « compte vérifié » par un membre. */
class VerificationController extends Controller
{
    private const COOLDOWN_DAYS = 30;

    public function create()
    {
        $user = Auth::user();
        $last = VerificationRequest::where('verifiable_type', User::class)->where('verifiable_id', $user->id)->latest()->first();
        return view('verification.create', [
            'last'       => $last,
            'categories' => VerificationRequest::CATEGORIES,
            'canApply'   => !$user->is_verified && (!$last || ($last->status === 'rejected' && $last->reviewed_at?->lte(now()->subDays(self::COOLDOWN_DAYS)))),
            'cooldown'   => self::COOLDOWN_DAYS,
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        abort_if($user->is_verified, 422, 'Votre compte est déjà vérifié.');
        abort_unless($user->email_verified_at, 422, 'Confirmez d\'abord votre adresse e-mail.');

        $last = VerificationRequest::where('verifiable_type', User::class)->where('verifiable_id', $user->id)->latest()->first();
        abort_if($last && $last->status === 'pending', 422, 'Une demande est déjà en cours d\'examen.');
        if ($last && $last->status === 'rejected' && $last->reviewed_at && $last->reviewed_at->gt(now()->subDays(self::COOLDOWN_DAYS))) {
            abort(422, 'Vous pourrez redéposer une demande '.$last->reviewed_at->copy()->addDays(self::COOLDOWN_DAYS)->diffForHumans().'.');
        }

        $data = $request->validate([
            'category'    => 'required|in:'.implode(',', array_keys(VerificationRequest::CATEGORIES)),
            'reason'      => 'required|string|min:30|max:2000',
            'id_document' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'proof'       => 'nullable|array|max:3',
            'proof.*'     => 'file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        // Pièces d'identité : disque PRIVÉ uniquement (jamais d'URL publique).
        $dir = "verification/{$user->id}";
        $docs = ['id' => $request->file('id_document')->store($dir, private_disk())];
        foreach ($request->file('proof', []) as $i => $f) {
            $docs['proof'][] = $f->store($dir, private_disk());
        }

        $demande = VerificationRequest::create([
            'verifiable_type' => User::class, 'verifiable_id' => $user->id,
            'category' => $data['category'], 'reason' => $data['reason'], 'documents' => $docs, 'status' => 'pending',
        ]);

        return $request->expectsJson()
            ? response()->json(['id' => $demande->id, 'status' => 'pending'], 201)
            : redirect()->route('verification.create')->with('success', 'Demande envoyée. Réponse sous quelques jours.');
    }
}
