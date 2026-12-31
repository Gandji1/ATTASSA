<?php

namespace App\Services;

use App\Models\PlatformRevenue;
use App\Models\Sticker;
use App\Models\StickerPack;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stickers et GIF, comme sur WhatsApp : des packs offerts, des packs que l'on achète une fois et garde pour toujours,
 * ses propres créations, et les favoris que l'on met de côté quand on en reçoit.
 */
class Autocollants
{
    public const MAX_CREATIONS = 200;

    public function packsAchetes(User $user): array
    {
        return DB::table('sticker_pack_purchases')->where('user_id', $user->id)->pluck('pack_id')->map(fn ($i) => (int) $i)->all();
    }

    /** Peut-on envoyer ce sticker ? Le sien, un pack offert ou acheté, ou un favori déjà mis de côté. */
    public function peutUtiliser(User $user, Sticker $sticker): bool
    {
        if ($sticker->owner_id === $user->id) return true;
        $pack = $sticker->pack;
        if ($pack && (in_array($pack->id, $this->packsAchetes($user), true) || ($pack->is_active && $pack->price === 0))) return true;

        return DB::table('sticker_favorites')->where('user_id', $user->id)->where('sticker_id', $sticker->id)->exists();
    }

    public function pourEnvoi(User $user, int $id): Sticker
    {
        $sticker = Sticker::with('pack')->find($id);
        abort_unless($sticker, 422, 'Ce sticker n\'existe plus.');
        abort_unless($this->peutUtiliser($user, $sticker), 403, 'Ce sticker fait partie d\'un pack que vous n\'avez pas encore.');

        return $sticker;
    }

    public function catalogue(User $user): array
    {
        $achetes = $this->packsAchetes($user);
        $packs = StickerPack::with('stickers')->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $achetes))
            ->orderBy('sort')->orderBy('id')->get()
            ->filter(fn ($p) => $p->stickers->isNotEmpty())
            ->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'price' => $p->price,
                'owned' => $p->price === 0 || in_array($p->id, $achetes, true),
                'kind' => $p->stickers->first()->kind,
                'items' => $p->stickers->map->fiche()->values(),
            ])->values();
        $favoris = Sticker::join('sticker_favorites as f', 'f.sticker_id', '=', 'stickers.id')->where('f.user_id', $user->id)
            ->orderByDesc('f.id')->select('stickers.*')->limit(300)->get();

        return [
            'packs'     => $packs,
            'mine'      => Sticker::where('owner_id', $user->id)->latest('id')->get()->map->fiche()->values(),
            'favorites' => $favoris->map->fiche()->values(),
            'balance'   => (float) Wallet::forUser($user)->balance,
        ];
    }

    /** Achat d'un pack : débité une seule fois du portefeuille, inscrit dans les recettes de la plateforme. */
    public function acheter(User $user, StickerPack $pack): void
    {
        abort_unless($pack->is_active, 422, 'Ce pack n\'est plus en vente.');
        abort_if($pack->price <= 0, 422, 'Ce pack est offert.');

        DB::transaction(function () use ($user, $pack) {
            $wallet = Wallet::forUser($user);
            // Deux appuis en même temps : le second attend la fin du premier, puis voit le pack déjà acheté
            Wallet::whereKey($wallet->id)->lockForUpdate()->first();
            abort_if(in_array($pack->id, $this->packsAchetes($user), true), 422, 'Vous avez déjà ce pack.');
            $ref = 'STK-'.Str::upper(Str::random(10));
            $wallet->debit($pack->price, "Pack de stickers « {$pack->name} »", $ref);
            DB::table('sticker_pack_purchases')->insert(['user_id' => $user->id, 'pack_id' => $pack->id, 'price' => $pack->price,
                'reference' => $ref, 'created_at' => now(), 'updated_at' => now()]);
            PlatformRevenue::inscrire('autocollants', $ref, ['gross' => $pack->price, 'payee_amount' => 0, 'commission' => $pack->price], $user->id);
        });
    }

    /** Supprime une création. Le fichier reste s'il a déjà été envoyé : les anciens messages ne se vident pas. */
    public function supprimer(Sticker $sticker): void
    {
        $url = $sticker->url;
        $sert = DB::table('messages')->where('sticker_url', $url)->orWhere('gif_url', $url)->exists()
            || DB::table('comments')->where('sticker_url', $url)->orWhere('gif_url', $url)->exists();
        $sticker->delete();
        if (! $sert && ! str_starts_with($sticker->path, '/')) Storage::disk(media_disk())->delete($sticker->path);
    }
}
