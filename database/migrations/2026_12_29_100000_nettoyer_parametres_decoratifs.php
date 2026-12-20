<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/** Retire les réglages qui n'étaient lus par aucun code (affichés mais sans effet) et plafonne la taille vidéo à 300 Mo (limite réelle du serveur). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['site_description', 'currency', 'currency_symbol', 'min_ad_budget', 'wallet_transfer_fee_pct'] as $k) {
            Setting::where('key', $k)->get()->each->delete();
        }
        Setting::where('key', 'max_video_size_mb')->get()->each(function ($s) {
            if ((int) $s->value > 300) $s->update(['value' => '300']);
        });
    }

    public function down(): void {}
};
