<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\PushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Envoi d'un push en tâche de fond (le service push distant peut être lent). */
class SendPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;
    public int $timeout = 60;

    public function __construct(public int $userId, public array $data) {}

    public function handle(PushService $push): void
    {
        if ($user = User::find($this->userId)) $push->send($user, $this->data);
    }
}
