<?php

use App\Models\Post;
use Illuminate\Database\Migrations\Migration;

/**
 * Pendant que le stockage refusait les fichiers, des publications sans texte ni fichier sont restées dans le fil
 * (la publication était enregistrée avant l'envoi). Elles sont retirées (suppression douce : rien n'est effacé).
 */
return new class extends Migration
{
    public function up(): void
    {
        Post::query()->whereIn('type', ['photo', 'video', 'audio'])->whereNull('shared_post_id')
            ->where(fn ($q) => $q->whereNull('content')->orWhere('content', ''))
            ->whereDoesntHave('media')
            ->where('created_at', '<', now()->subMinutes(30))   // jamais une publication en cours d'envoi
            ->get()->each->delete();
    }

    public function down(): void {}
};
