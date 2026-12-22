<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ImportSoundJob;
use App\Models\Sound;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Bibliothèque de sons Attasa : musiques et ambiances libres de droits mises à disposition de tous les membres (onglet « Bibliothèque »).
 * L'administration y ajoute un fichier audio ou vidéo de n'importe quel format (converti comme un son de membre) et note la source / licence.
 */
class SoundLibraryController extends Controller
{
    public function index()
    {
        return view('admin.sound-library.index', [
            'sounds' => Sound::where('origin', 'library')->with('user')->withCount(['reels as uses_count' => fn ($r) => $r->where('remix_type', 'sound')])->latest('id')->paginate(30),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'file'         => 'required|file|max:307200',
            'title'        => 'required|string|max:80',
            'artist'       => 'nullable|string|max:80',
            'category'     => 'nullable|in:'.implode(',', array_keys(Sound::CATEGORIES)),
            'license_note' => 'required|string|max:200',
        ], ['license_note.required' => 'Indiquez la source ou la licence du son (ex. « Création Attasa », « CC0 — freesound.org »).']);

        $path = 'sounds/raw/'.date('Y/m').'/'.Str::random(40);
        Storage::disk(media_disk())->putFileAs(dirname($path), $request->file('file'), basename($path));
        $sound = Sound::create([
            'user_id' => $request->user()->id, 'title' => trim($data['title']), 'artist' => trim((string) ($data['artist'] ?? '')) ?: 'Attasa',
            'category' => $data['category'] ?? null, 'visibility' => 'public', 'origin' => 'library', 'status' => 'processing',
            'audio_path' => $path, 'duration' => 0, 'license_note' => $data['license_note'], 'rights_confirmed_at' => now(), 'import_opts' => ['start' => 0],
        ]);
        ImportSoundJob::dispatch($sound->id);
        Audit::log('sound_library_add', $sound, ['title' => $sound->title, 'licence' => $sound->license_note]);

        return back()->with('success', 'Son ajouté : il sera disponible dans la bibliothèque dès que sa conversion sera terminée.');
    }

    public function destroy(Sound $sound)
    {
        abort_unless($sound->origin === 'library', 404);
        $path = $sound->audio_path;
        Audit::log('sound_library_delete', $sound, ['title' => $sound->title]);
        $sound->delete();
        if ($path && ! Sound::where('audio_path', $path)->exists()) {
            try { Storage::disk(media_disk())->delete($path); } catch (\Throwable) {}
        }
        return back()->with('success', 'Son retiré de la bibliothèque. Les reels déjà publiés ne changent pas.');
    }
}
