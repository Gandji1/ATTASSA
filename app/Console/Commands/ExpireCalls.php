<?php
namespace App\Console\Commands;

use App\Services\Calls\CallService;
use Illuminate\Console\Command;

class ExpireCalls extends Command
{
    protected $signature = 'calls:expire';
    protected $description = 'Passe en « manqué » les appels restés sans réponse';

    public function handle(CallService $calls): int
    {
        $this->info($calls->expireRinging().' appel(s) manqué(s).');
        return self::SUCCESS;
    }
}
