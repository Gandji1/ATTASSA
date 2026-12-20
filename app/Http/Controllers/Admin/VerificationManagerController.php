<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Notifications\VerificationDecided;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VerificationManagerController extends Controller
{
    public function index(Request $request)
    {
        $status = in_array($request->query('status'), ['approved', 'rejected', 'all'], true) ? $request->query('status') : 'pending';
        $requests = VerificationRequest::with('verifiable', 'reviewedBy')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = trim((string) $request->q);
                $q->where('verifiable_type', User::class)->whereIn('verifiable_id', User::query()->select('id')
                    ->where(fn ($u) => $u->whereLike('first_name', "%$t%")->orWhereLike('last_name', "%$t%")->orWhereLike('username', "%$t%")->orWhereLike('email', "%$t%")));
            })
            ->orderByRaw("case status when 'pending' then 0 else 1 end")->orderByRaw("case when status = 'pending' then created_at end asc")->latest('id')
            ->paginate(20)->withQueryString();

        // Éléments d'aide à la décision, calculés en bloc (pas de requête par ligne)
        $ids = $requests->getCollection()->where('verifiable_type', User::class)->pluck('verifiable_id')->unique()->values();
        $meta = [];
        if ($ids->isNotEmpty()) {
            $followers = DB::table('follows')->whereIn('following_id', $ids)->selectRaw('following_id as id, COUNT(*) as n')->groupBy('following_id')->pluck('n', 'id');
            $posts = DB::table('posts')->whereIn('user_id', $ids)->selectRaw('user_id as id, COUNT(*) as n')->groupBy('user_id')->pluck('n', 'id');
            $warnings = DB::table('user_warnings')->whereIn('user_id', $ids)->selectRaw('user_id as id, COUNT(*) as n')->groupBy('user_id')->pluck('n', 'id');
            $refused = VerificationRequest::where('verifiable_type', User::class)->whereIn('verifiable_id', $ids)->where('status', 'rejected')->selectRaw('verifiable_id as id, COUNT(*) as n')->groupBy('verifiable_id')->pluck('n', 'id');
            foreach ($ids as $id) $meta[$id] = ['followers' => (int) ($followers[$id] ?? 0), 'posts' => (int) ($posts[$id] ?? 0), 'warnings' => (int) ($warnings[$id] ?? 0), 'refused' => (int) ($refused[$id] ?? 0)];
        }
        $counts = VerificationRequest::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        return view('admin.verification.index', compact('requests', 'status', 'meta', 'counts'));
    }

    /** Pièce justificative : lue sur le disque privé, réservée aux administrateurs. */
    public function document(VerificationRequest $verification, string $key, int $i = 0)
    {
        abort_unless($verification->status === 'pending', 404);   // les pièces sont effacées après décision
        $docs = $verification->documents ?? [];
        $path = $key === 'id' ? ($docs['id'] ?? null) : ($docs['proof'][$i] ?? null);
        abort_unless($path && Storage::disk(private_disk())->exists($path), 404);
        // Une pièce d'identité consultée est une donnée personnelle lue : on garde la trace de qui, quand, laquelle.
        \App\Support\Audit::log('verification_document_view', $verification, ['document' => $key === 'id' ? 'pièce d\'identité' : 'justificatif '.($i + 1)]);

        return Storage::disk(private_disk())->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function approve(Request $request, VerificationRequest $verification)
    {
        abort_unless($verification->status === 'pending', 409, 'Demande déjà traitée.');
        $data = $request->validate(['note' => 'nullable|string|max:500']);
        DB::transaction(function () use ($verification, $data) {
            $this->decide($verification, 'approved', $data['note'] ?? null);
            if ($verification->verifiable_type === User::class) {
                User::whereKey($verification->verifiable_id)->update(['is_verified' => true]);
            } elseif ($verification->verifiable) {
                $verification->verifiable->update(['is_verified' => true]);
            }
        });
        return $request->expectsJson() ? response()->json(['status' => 'approved']) : back()->with('success', 'Badge accordé.');
    }

    public function reject(Request $request, VerificationRequest $verification)
    {
        abort_unless($verification->status === 'pending', 409, 'Demande déjà traitée.');
        $data = $request->validate(['note' => 'required|string|max:500']);
        DB::transaction(fn () => $this->decide($verification, 'rejected', $data['note']));
        return $request->expectsJson() ? response()->json(['status' => 'rejected']) : back()->with('success', 'Demande refusée.');
    }

    private function decide(VerificationRequest $v, string $status, ?string $note): void
    {
        // Deux administrateurs ne peuvent pas trancher la même demande : on verrouille puis on revérifie.
        $v = VerificationRequest::whereKey($v->id)->lockForUpdate()->firstOrFail();
        abort_unless($v->status === 'pending', 409, 'Demande déjà traitée.');
        // Les pièces d'identité ne sont pas conservées au-delà de la décision.
        foreach (array_filter([$v->documents['id'] ?? null, ...($v->documents['proof'] ?? [])]) as $path) {
            Storage::disk(private_disk())->delete($path);
        }
        $v->update(['status' => $status, 'admin_note' => $note, 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'documents' => null]);

        \App\Support\Audit::log('verification_'.$status, $v, ['note' => $note]);
        if ($v->verifiable_type === User::class && ($u = User::find($v->verifiable_id))) {
            $u->notify(new VerificationDecided($v));
        }
    }
}
