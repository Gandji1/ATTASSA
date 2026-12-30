<?php

namespace App\Jobs;

use App\Models\Diffusion;
use App\Models\User;
use App\Services\MessageEquipe;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Envoie une diffusion par petits lots, l'un après l'autre : la file reste disponible pour le reste, et la reprise
 * après une coupure repart du dernier membre servi (personne ne reçoit deux fois le message).
 */
class EnvoyerDiffusion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const LOT = 50;

    public int $tries = 3;
    public int $timeout = 80;

    public function __construct(public int $diffusionId) {}

    public function handle(MessageEquipe $messages): void
    {
        $diffusion = Diffusion::find($this->diffusionId);
        if (! $diffusion || $diffusion->finished_at) return;
        $equipe = User::find($diffusion->sender_id);
        if (! $equipe) return;

        $membres = Diffusion::destinataires($equipe->id, $diffusion->country)
            ->where('id', '>', $diffusion->last_user_id)->where('created_at', '<=', $diffusion->created_at)
            ->orderBy('id')->limit(self::LOT)->get();

        foreach ($membres as $membre) {
            // Marqué avant l'envoi : une reprise ne renvoie jamais un message déjà parti
            $diffusion->forceFill(['last_user_id' => $membre->id])->save();
            try {
                if ($messages->envoyer($equipe, $membre, $diffusion->textePour($membre))) $diffusion->increment('sent');
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if ($membres->count() < self::LOT) {
            $diffusion->forceFill(['finished_at' => now()])->save();
        } else {
            self::dispatch($diffusion->id);
        }
    }
}
