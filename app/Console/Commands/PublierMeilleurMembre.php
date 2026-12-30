<?php

namespace App\Console\Commands;

use App\Services\MeilleurMembre;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PublierMeilleurMembre extends Command
{
    protected $signature = 'membres:meilleur';
    protected $description = 'Met à l\'honneur le meilleur membre de la semaine, au jour et à l\'heure réglés.';

    public function handle(MeilleurMembre $service): int
    {
        if ($d = $service->publier()) {
            Log::info("Meilleur membre de la semaine publié : membre #{$d->user_id}, score {$d->score}.");
            $this->info("Publié : membre #{$d->user_id}.");
        } else {
            $this->line('Rien à publier pour le moment.');
        }

        return self::SUCCESS;
    }
}
