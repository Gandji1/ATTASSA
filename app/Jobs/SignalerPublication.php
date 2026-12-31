<?php
namespace App\Jobs;

use App\Services\Direct\CompteursDirects;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Dernier mot d'une rafale : après une seconde de calme, on renvoie les totaux à jour. */
class SignalerPublication implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $postId) {}

    public function handle(CompteursDirects $compteurs): void
    {
        $compteurs->diffuser($this->postId);
    }
}
