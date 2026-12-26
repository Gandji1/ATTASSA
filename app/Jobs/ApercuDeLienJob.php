<?php

namespace App\Jobs;

use App\Events\MessageUpdated;
use App\Models\Message;
use App\Services\Messaging\ApercuDeLien;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Va chercher le titre de la page dont le lien vient d'être envoyé, puis complète le message. */
class ApercuDeLienJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 30;

    public function __construct(public int $messageId) {}

    public function handle(ApercuDeLien $apercu): void
    {
        $m = Message::find($this->messageId);
        if (! $m || $m->is_deleted_for_all) return;
        $lien = ApercuDeLien::premierLien($m->content);
        $carte = $lien ? $apercu->lire($lien) : null;
        if (! $carte) return;
        $meta = ($m->meta ?? []) + ['preview' => $carte];
        $m->forceFill(['meta' => $meta])->saveQuietly();
        rescue(fn () => broadcast(new MessageUpdated($m->conversation_id, $m->id, ['meta' => $meta])), report: false);
    }
}
