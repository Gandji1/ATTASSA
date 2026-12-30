<?php

use App\Models\Setting;
use App\Services\FinanceRates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Le gain pour 1000 vues pouvait être enregistré à deux endroits (Paramètres et Finances), celui de Paramètres
 * l'emportant sans que Finances le montre. Il n'est plus enregistré que par Finances : la valeur saisie dans
 * Paramètres, s'il y en a une, y est reportée (elle était celle en vigueur).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) return;
        $row = Setting::where('key', 'site.config')->first();
        $config = $row ? (json_decode((string) $row->value, true) ?: []) : [];
        if (! array_key_exists('creator_rate', $config)) return;

        $finance = Setting::firstOrNew(['key' => FinanceRates::KEY]);
        $values = json_decode((string) $finance->value, true) ?: [];
        $values['creator_rate_1000_views'] = (float) $config['creator_rate'];
        $finance->fill(['value' => json_encode($values), 'type' => 'json', 'group' => 'finance', 'label' => 'Taux de commission et retraits'])->save();

        unset($config['creator_rate']);
        $row->update(['value' => json_encode($config)]);
    }

    public function down(): void
    {
        // Rien à défaire : la valeur reste en vigueur.
    }
};
