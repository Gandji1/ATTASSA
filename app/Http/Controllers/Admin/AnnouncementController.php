<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnnouncementDismissal;
use App\Models\SystemAnnouncement;
use App\Services\AnnouncementFeedService;
use App\Services\MediaService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/**
 * Annonces de la plateforme. Deux façons de les diffuser, au choix de l'administrateur :
 *  • en bandeau en haut de l'écran, masquable (information de service) ;
 *  • épinglée en PREMIÈRE PUBLICATION du fil, avec photos et vidéos, pendant toute la période
 *    programmée (féliciter le meilleur membre du mois, mettre en avant un contenu…).
 */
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
            // Épinglée en première publication du fil, avec ses photos et ses vidéos
            'pin_in_feed' => 'nullable|boolean',
            'media'       => 'nullable|array|max:'.MediaService::limits()['files'],
            // Photos et vidéos de téléphone, tous formats (y compris HEIC et 3GP) : le même filtre
            // que pour une publication ordinaire, au lieu d'une liste qui refuserait un fichier banal.
            'media.*'     => ['file', 'max:'.(min(MediaService::limits()['video'], 500) * 1024), function ($attribut, $valeur, $erreur) {
                $mime = (string) $valeur->getMimeType();
                $ext  = strtolower($valeur->getClientOriginalExtension());
                $ok = str_starts_with($mime, 'image/') || str_starts_with($mime, 'video/')
                    || in_array($ext, ['heic', 'heif', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'mp4', 'mov', 'm4v', '3gp', 'mkv', 'webm', 'avi'], true);
                if (! $ok) $erreur(__('Ce fichier n\'est ni une photo ni une vidéo.'));
            }],
        ];
    }

    public function index()
    {
        $annonces = SystemAnnouncement::with('creator', 'feedPost.media')->withCount('dismissals')->latest()->paginate(30);

        return view('admin.announcements.index', [
            'announcements' => $annonces,
            'types'         => SystemAnnouncement::TYPES,
            // Résumé : combien d'annonces s'affichent vraiment en ce moment, et pourquoi les autres non
            'enCours'       => SystemAnnouncement::active()->count(),
            'epinglees'     => SystemAnnouncement::active()->where('pin_in_feed', true)->count(),
            'aVenir'        => SystemAnnouncement::where('is_active', true)->whereNotNull('starts_at')->where('starts_at', '>', now())->count(),
            'terminees'     => SystemAnnouncement::where('is_active', true)->whereNotNull('ends_at')->where('ends_at', '<', now())->count(),
            'eteintes'      => SystemAnnouncement::where('is_active', false)->count(),
        ]);
    }

    /** Remet l'annonce sous les yeux de ceux qui l'avaient masquée avec la croix. */
    public function unhideForEveryone(SystemAnnouncement $announcement)
    {
        $n = AnnouncementDismissal::where('announcement_id', $announcement->id)->delete();
        $this->oublier();
        Audit::log('announcement_update', $announcement, ['reaffichee_pour' => $n]);
        return response()->json(['ok' => true, 'rendue_visible_pour' => $n]);
    }

    public function store(Request $request)
    {
        // Au-delà de post_max_size, PHP vide la requête : sans ce garde-fou, l'administrateur
        // ne verrait qu'un « titre obligatoire » incompréhensible.
        if ($request->isMethod('post') && $request->header('Content-Length') > 0 && ! $request->has('title')) {
            return response()->json(['message' => __('Fichiers trop lourds pour le serveur : réduisez la vidéo ou envoyez-en moins.')], 422);
        }

        $data = $request->validate($this->rules());
        $fichiers = $request->file('media', []);
        // Une annonce qui porte des photos ou des vidéos est faite pour être vue dans le fil :
        // elle y est épinglée d'office, sauf si l'administrateur dit le contraire.
        $epingler = $request->has('pin_in_feed') ? (bool) ($data['pin_in_feed'] ?? false) : ! empty($fichiers);

        $a = SystemAnnouncement::create(collect($data)->except(['media', 'pin_in_feed'])->all()
            + ['type' => $data['type'] ?? 'info', 'is_active' => true, 'pin_in_feed' => $epingler, 'created_by' => $request->user()->id]);

        $service = app(AnnouncementFeedService::class);
        $post = $service->sync($a, $fichiers);
        $this->oublier();
        Audit::log('announcement_create', $a, ['title' => $a->title, 'epinglee' => $epingler, 'medias' => count($fichiers)]);
        $enregistres = $post ? $post->media()->count() : 0;
        return response()->json([
            'success' => true,
            'id'      => $a->id,
            'post_id' => $post?->id,
            'medias'  => $enregistres,
            // L'administrateur doit savoir tout de suite si une photo n'a pas pu être enregistrée
            'refuses' => $service->refuses,
            'avertissement' => count($fichiers) && ! $enregistres
                ? __('Aucun fichier n\'a pu être enregistré. :raisons', ['raisons' => implode(' — ', $service->refuses) ?: __('Vérifiez le format et la taille.')])
                : null,
        ], 201);
    }

    public function update(Request $request, SystemAnnouncement $announcement)
    {
        $data = $request->validate(['is_active' => 'sometimes|boolean'] + array_map(fn ($r) => is_string($r) ? str_replace('required|', 'sometimes|required|', $r) : $r, $this->rules()));
        $fichiers = $request->file('media', []);
        $announcement->update(collect($data)->except(['media'])->all());
        app(AnnouncementFeedService::class)->sync($announcement->fresh(), $fichiers);
        $this->oublier();
        Audit::log('announcement_update', $announcement, collect($data)->except(['media'])->all());
        return response()->json(['success' => true, 'is_active' => $announcement->is_active]);
    }

    public function destroy(SystemAnnouncement $announcement)
    {
        Audit::log('announcement_delete', $announcement, ['title' => $announcement->title]);
        app(AnnouncementFeedService::class)->retract($announcement);
        $announcement->delete();
        $this->oublier();
        return response()->json(['deleted' => true]);
    }

    /** Les deux caches de diffusion : le bandeau et la publication épinglée. */
    private function oublier(): void
    {
        Cache::forget('announcements.active.v2');
        Cache::forget('announcements.pinned_post_id');
    }

    /** Un membre masque une annonce (sauf les annonces « importantes »). */
    public function dismiss(Request $request, SystemAnnouncement $announcement)
    {
        abort_if($announcement->type === 'danger', 422, 'Cette annonce ne peut pas être masquée.');
        AnnouncementDismissal::firstOrCreate(['user_id' => $request->user()->id, 'announcement_id' => $announcement->id]);
        return response()->json(['dismissed' => true]);
    }
}
