<?php

namespace App\Http\Controllers;

use App\Models\Sticker;
use App\Models\StickerPack;
use App\Services\Autocollants;
use App\Services\ImageProcessor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StickerController extends Controller
{
    public function __construct(private Autocollants $autocollants) {}

    public function index()
    {
        return response()->json($this->autocollants->catalogue(Auth::user()));
    }

    /** Créer son sticker à partir d'une photo, ou ajouter son GIF. */
    public function store(Request $request, ImageProcessor $images)
    {
        $request->validate(['file' => 'required|file|mimetypes:image/png,image/jpeg,image/webp,image/gif|max:4096'],
            ['file.mimetypes' => 'Choisissez une image (JPG, PNG, WebP) ou un GIF.', 'file.max' => 'Ce fichier dépasse 4 Mo.']);
        $file = $request->file('file');
        $gif = $file->getMimeType() === 'image/gif';
        abort_if($gif && $file->getSize() > 2 * 1024 * 1024, 422, 'Un GIF ne doit pas dépasser 2 Mo.');
        $me = Auth::user();
        abort_if(Sticker::where('owner_id', $me->id)->count() >= Autocollants::MAX_CREATIONS, 422, 'Vous avez atteint la limite de '.Autocollants::MAX_CREATIONS.' créations : supprimez-en pour en ajouter.');

        $fiche = $images->store($file, 'stickers/'.date('Y/m'), 'sticker');
        $sticker = Sticker::create(['owner_id' => $me->id, 'kind' => $gif ? 'gif' : 'sticker', 'path' => $fiche['path']]);

        return response()->json($sticker->fiche(), 201);
    }

    public function destroy(Sticker $sticker)
    {
        abort_unless($sticker->owner_id === Auth::id(), 403);
        $this->autocollants->supprimer($sticker);

        return response()->json(['deleted' => true]);
    }

    /**
     * Mettre de côté (ou retirer) un sticker ou un GIF, depuis le choix ou depuis un message reçu (par son adresse).
     * Ceux d'un pack payant ne se gardent qu'après l'achat : la réponse indique alors le pack.
     */
    public function keep(Request $request)
    {
        $data = $request->validate(['id' => 'nullable|integer', 'url' => 'required_without:id|nullable|string|max:255']);
        $me = Auth::user();
        $sticker = ! empty($data['id']) ? Sticker::with('pack')->find($data['id']) : $this->parAdresse($data['url']);
        abort_unless($sticker, 404, 'Ce sticker n\'est plus disponible.');

        $deja = DB::table('sticker_favorites')->where('user_id', $me->id)->where('sticker_id', $sticker->id);
        if ($deja->exists()) {
            if (! empty($data['url'])) return response()->json(['favorite' => true]);   // « garder » ne retire jamais
            $deja->delete();

            return response()->json(['favorite' => false]);
        }
        // Les créations d'un membre circulent librement ; un pack payant se garde après achat
        if (! $sticker->owner_id && ! $this->autocollants->peutUtiliser($me, $sticker)) {
            return response()->json(['message' => 'Ce sticker fait partie du pack « '.$sticker->pack?->name.' ».', 'pack' => $sticker->pack_id], 402);
        }
        DB::table('sticker_favorites')->insertOrIgnore(['user_id' => $me->id, 'sticker_id' => $sticker->id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['favorite' => true]);
    }

    private function parAdresse(string $url): ?Sticker
    {
        // Fourni avec le site : l'adresse est le chemin ; envoyé par un membre : on retrouve le fichier par son nom
        $exact = Sticker::with('pack')->where('path', $url)->first();
        if ($exact) return $exact;
        if (! preg_match('#(stickers/\d{4}/\d{2}/[A-Za-z0-9]+\.[a-z]{3,4})$#', $url, $m)) return null;

        return Sticker::with('pack')->where('path', $m[1])->first();
    }

    public function buy(StickerPack $pack)
    {
        $this->autocollants->acheter(Auth::user(), $pack);

        return response()->json($this->autocollants->catalogue(Auth::user()));
    }
}
