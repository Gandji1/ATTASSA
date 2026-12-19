<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Notifications\VerificationDecided;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class VerificationManagerController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status', 'pending');
        $requests = VerificationRequest::with('verifiable', 'reviewedBy')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByRaw("case status when 'pending' then 0 else 1 end")->latest()->paginate(20)->withQueryString();
        return view('admin.verification.index', compact('requests', 'status'));
    }

    /** Pièce justificative : lue sur le disque privé, réservée aux administrateurs. */
    public function document(VerificationRequest $verification, string $key, int $i = 0)
    {
        abort_unless($verification->status === 'pending', 404);   // les pièces sont effacées après décision
        $docs = $verification->documents ?? [];
        $path = $key === 'id' ? ($docs['id'] ?? null) : ($docs['proof'][$i] ?? null);
        abort_unless($path && Storage::disk(private_disk())->exists($path), 404);

        return Storage::disk(private_disk())->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function approve(Request $request, VerificationRequest $verification)
    {
        abort_unless($verification->status === 'pending', 409, 'Demande déjà traitée.');
        $data = $request->validate(['note' => 'nullable|string|max:500']);
        $this->decide($verification, 'approved', $data['note'] ?? null);

        if ($verification->verifiable_type === User::class) {
            User::whereKey($verification->verifiable_id)->update(['is_verified' => true]);
        } elseif ($verification->verifiable) {
            $verification->verifiable->update(['is_verified' => true]);
        }
        return $request->expectsJson() ? response()->json(['status' => 'approved']) : back()->with('success', 'Badge accordé.');
    }

    public function reject(Request $request, VerificationRequest $verification)
    {
        abort_unless($verification->status === 'pending', 409, 'Demande déjà traitée.');
        $data = $request->validate(['note' => 'required|string|max:500']);
        $this->decide($verification, 'rejected', $data['note']);
        return $request->expectsJson() ? response()->json(['status' => 'rejected']) : back()->with('success', 'Demande refusée.');
    }

    private function decide(VerificationRequest $v, string $status, ?string $note): void
    {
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
