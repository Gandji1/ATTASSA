<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnnouncementDismissal;
use App\Models\SystemAnnouncement;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/** Annonces système : diffusées en bandeau à tous les membres, masquables individuellement. */
class AnnouncementController extends Controller
{
    private function rules(): array
    {
        return [
            'title'     => 'required|string|max:100',
            'content'   => 'required|string|max:1000',
            'type'      => ['nullable', Rule::in(array_keys(SystemAnnouncement::TYPES))],
            'starts_at' => 'nullable|date',
            'ends_at'   => 'nullable|date|after:starts_at',
        ];
    }

    public function index()
    {
        return view('admin.announcements.index', ['announcements' => SystemAnnouncement::with('creator')->latest()->paginate(30), 'types' => SystemAnnouncement::TYPES]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $a = SystemAnnouncement::create($data + ['type' => $data['type'] ?? 'info', 'is_active' => true, 'created_by' => $request->user()->id]);
        Cache::forget('announcements.active');
        Audit::log('announcement_create', $a, ['title' => $a->title]);
        return response()->json(['success' => true, 'id' => $a->id], 201);
    }

    public function update(Request $request, SystemAnnouncement $announcement)
    {
        $data = $request->validate(['is_active' => 'sometimes|boolean'] + array_map(fn ($r) => is_string($r) ? str_replace('required|', 'sometimes|required|', $r) : $r, $this->rules()));
        $announcement->update($data);
        Cache::forget('announcements.active');
        Audit::log('announcement_update', $announcement, $data);
        return response()->json(['success' => true, 'is_active' => $announcement->is_active]);
    }

    public function destroy(SystemAnnouncement $announcement)
    {
        Audit::log('announcement_delete', $announcement, ['title' => $announcement->title]);
        $announcement->delete();
        Cache::forget('announcements.active');
        return response()->json(['deleted' => true]);
    }

    /** Un membre masque une annonce (sauf les annonces « importantes »). */
    public function dismiss(Request $request, SystemAnnouncement $announcement)
    {
        abort_if($announcement->type === 'danger', 422, 'Cette annonce ne peut pas être masquée.');
        AnnouncementDismissal::firstOrCreate(['user_id' => $request->user()->id, 'announcement_id' => $announcement->id]);
        return response()->json(['dismissed' => true]);
    }
}
