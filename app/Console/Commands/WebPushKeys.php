<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class WebPushKeys extends Command
{
    protected $signature = 'webpush:keys';
    protected $description = 'Génère une paire de clés VAPID pour les notifications push (à faire une seule fois)';

    public function handle(): int
    {
        if (filled(config('webpush.public_key'))) {
            $this->warn('Des clés VAPID sont déjà configurées : les remplacer désabonne tous les appareils. Les nouvelles clés sont tout de même affichées.');
        }
        $k = VAPID::createVapidKeys();
        $this->line('Ajoutez ces deux variables dans l\'environnement de l\'application (Coolify → Environment Variables), puis redéployez :');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$k['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$k['privateKey']);
        $this->newLine();
        $this->comment('La clé privée est un secret : ne la committez pas et ne la partagez pas.');
        return self::SUCCESS;
    }
}
