<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sticker;
use App\Models\StickerPack;
use App\Services\Autocollants;
use App\Services\ImageProcessor;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Packs de stickers et de GIF proposés aux membres : nom, prix (0 = offert), dessins. */
class StickerController extends Controller
{
    public function index()
    {
        return view('admin.stickers.index', [
            'packs' => StickerPack::with('stickers')->orderBy('sort')->orderBy('id')->get(),
            'ventes' => DB::table('sticker_pack_purchases')->selectRaw('pack_id, count(*) as nombre, sum(price) as total')->groupBy('pack_id')->get()->keyBy('pack_id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);
        $pack = StickerPack::create($data + ['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)), 'sort' => (int) StickerPack::max('sort') + 1]);
        Audit::log('sticker_pack_add', $pack, ['name' => $pack->name, 'price' => $pack->price]);

        return back()->with('success', 'Pack créé : ajoutez-lui des images.');
    }

    public function update(Request $request, StickerPack $pack)
    {
        $pack->update($this->valider($request) + ['is_active' => $request->boolean('is_active')]);
        Audit::log('sticker_pack_update', $pack, ['name' => $pack->name, 'price' => $pack->price, 'active' => $pack->is_active]);

        return back()->with('success', 'Pack mis à jour.');
    }

    private function valider(Request $request): array
    {
        return $request->validate(['name' => 'required|string|max:60', 'price' => 'required|integer|min:0|max:100000']);
    }

    public function addStickers(Request $request, StickerPack $pack, ImageProcessor $images)
    {
        // Jamais de SVG envoyé par formulaire : il peut contenir du script
        $request->validate(['files' => 'required|array|max:40', 'files.*' => 'file|mimetypes:image/png,image/jpeg,image/webp,image/gif|max:4096']);
        foreach ($request->file('files') as $file) {
            $gif = $file->getMimeType() === 'image/gif';
            $fiche = $images->store($file, 'stickers/'.date('Y/m'), 'sticker');
            Sticker::create(['pack_id' => $pack->id, 'kind' => $gif ? 'gif' : 'sticker', 'path' => $fiche['path'],
                'label' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 80, '')]);
        }
        Audit::log('sticker_add', $pack, ['name' => $pack->name, 'count' => count($request->file('files'))]);

        return back()->with('success', 'Images ajoutées au pack.');
    }

    public function destroySticker(Sticker $sticker, Autocollants $autocollants)
    {
        abort_unless($sticker->pack_id, 404);
        Audit::log('sticker_delete', $sticker->pack, ['name' => $sticker->pack->name, 'sticker' => $sticker->label]);
        $autocollants->supprimer($sticker);

        return back()->with('success', 'Image retirée du pack.');
    }
}
