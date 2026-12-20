<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/** Remet le mot de passe du compte super-admin à la valeur de ADMIN_PASSWORD (compte perdu ou mot de passe oublié). */
class AdminResetPassword extends Command
{
    protected $signature = 'admin:reset-password {--email=admin@attasabook.com}';
    protected $description = 'Réinitialise le mot de passe du compte administrateur avec ADMIN_PASSWORD';

    public function handle(): int
    {
        $password = (string) config('app.admin_password');
        if (strlen($password) < 12) {
            $this->error('ADMIN_PASSWORD (12 caractères minimum) doit être défini.');
            return self::FAILURE;
        }
        $user = User::where('email', mb_strtolower($this->option('email')))->first();
        if (! $user) {
            $this->error('Compte introuvable : '.$this->option('email'));
            return self::FAILURE;
        }
        $user->forceFill(['password' => Hash::make($password), 'is_active' => true, 'remember_token' => null])->save();
        $user->tokens()?->delete();
        $this->info('Mot de passe de '.$user->email.' réinitialisé.');
        return self::SUCCESS;
    }
}
