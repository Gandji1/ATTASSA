<?php

use App\Models\User;
use App\Services\Dotation;
use Illuminate\Database\Migrations\Migration;

/**
 * Demande du propriétaire : la dotation de bienvenue est aussi versée, une seule fois, à tous les membres déjà inscrits,
 * au montant réglé dans l'administration au moment de la mise en ligne. Le bilan est écrit dans le journal du serveur.
 */
return new class extends Migration {
    // Chaque versement est validé séparément : un nouvel essai reprend là où l'on s'est arrêté, sans rien verser deux fois
    public $withinTransaction = false;

    public function up(): void
    {
        if (! User::exists()) return;   // installation neuve

        $dotation = app(Dotation::class);
        $bilan = $dotation->rattraper();
        fwrite(STDERR, sprintf("[dotation] montant %d XOF ; %d membre(s) crédité(s) ; %d peuvent la retirer ; %d sans dotation\n",
            $dotation->montant(), $bilan['credites'], $bilan['retirables'], $bilan['restants']));
    }

    public function down(): void
    {
        // L'argent versé ne se reprend pas
    }
};
