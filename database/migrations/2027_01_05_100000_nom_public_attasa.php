<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * Le nom affiché au public est « Attasa » (le dépôt et le code gardent « Attasa Book »).
 * On ne change PAS la variable APP_NAME : elle sert à nommer le cookie de session et les préfixes Redis ; la modifier
 * déconnecterait tout le monde et ferait perdre les tâches en attente. Le réglage « Nom du site » (administration) la remplace à l'affichage.
 * Un nom personnalisé par l'administrateur n'est jamais écrasé.
 */
return new class extends Migration
{
    public function up(): void
    {
        $nom = Setting::where('key', 'site_name')->first();
        if (! $nom) {
            Setting::create(['key' => 'site_name', 'value' => 'Attasa', 'type' => 'string', 'group' => 'general', 'label' => 'Nom du site']);
        } elseif (trim((string) $nom->value) === 'Attasa Book') {
            $nom->update(['value' => 'Attasa']);
        }

        $msg = Setting::where('key', 'maintenance_message')->first();
        if ($msg && str_contains((string) $msg->value, 'Attasa Book')) {
            $msg->update(['value' => str_replace('Attasa Book', 'Attasa', (string) $msg->value)]);
        }
    }

    public function down(): void
    {
        // Pas de retour en arrière : le nom public reste « Attasa ».
    }
};
