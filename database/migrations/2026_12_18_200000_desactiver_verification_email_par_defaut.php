<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * Inscription par numéro de téléphone : l'adresse e-mail est facultative et ne bloque plus l'accès.
 * Le réglage d'administration « Vérification email » passe à « non » (il reste réactivable dans l'administration).
 * Passer par le modèle vide aussi le cache du réglage (sinon l'ancienne valeur reste lue jusqu'à une heure).
 */
return new class extends Migration
{
    public function up(): void
    {
        Setting::updateOrCreate(
            ['key' => 'require_email_verification'],
            ['value' => '0', 'type' => 'boolean', 'group' => 'general', 'label' => 'Vérification email'],
        );
    }

    public function down(): void
    {
        // Réglage d'administration : on ne le remet pas à « oui » automatiquement.
    }
};
