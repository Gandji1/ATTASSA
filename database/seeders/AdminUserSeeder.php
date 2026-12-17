<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // Mot de passe admin : ADMIN_PASSWORD dans .env ; en local, valeur de démo ;
        // ailleurs, mot de passe aléatoire affiché une seule fois.
        // En production, le mot de passe vient obligatoirement de ADMIN_PASSWORD : un mot de passe
        // généré s'afficherait dans les journaux de déploiement.
        if (app()->environment('production')) {
            $fourni = (string) config('app.admin_password');
            if (strlen($fourni) < 12) {
                throw new \RuntimeException('ADMIN_PASSWORD (12 caractères minimum) est obligatoire en production.');
            }
        }
        $adminPassword = config('app.admin_password') ?: (app()->environment('local') ? 'Admin@2024!' : \Illuminate\Support\Str::password(16));
        if (!config('app.admin_password') && !app()->environment(['local', 'production'])) {
            $this->command?->warn("Mot de passe admin généré (à noter) : {$adminPassword}");
        }

        // Super Admin
        $admin = User::firstOrCreate(['email' => 'admin@attasabook.com'], [
            'first_name'        => 'Admin',
            'last_name'         => 'Attasa',
            'username'          => 'admin',
            'password'          => Hash::make($adminPassword),
            'email_verified_at' => now(),
            'is_verified'       => true,
            'is_active'         => true,
            'theme'             => 'orange',
            'language'          => 'fr',
        ]);
        $admin->assignRole('super-admin');
        if (!$admin->wallet) Wallet::create(['user_id' => $admin->id, 'balance' => 0]);

        // Utilisateur démo (jamais en production)
        if (!app()->environment(['local','staging'])) return;

        $demo = User::firstOrCreate(['email' => 'demo@attasabook.com'], [
            'first_name'        => 'Demo',
            'last_name'         => 'Utilisateur',
            'username'          => 'demouser',
            'password'          => Hash::make('Demo@2024!'),
            'email_verified_at' => now(),
            'is_active'         => true,
            'theme'             => 'blue',
            'language'          => 'fr',
        ]);
        $demo->assignRole('user');
        if (!$demo->wallet) Wallet::create(['user_id' => $demo->id, 'balance' => 5000]);

        $this->command->info('✅ Comptes admin et démo créés');
        $this->command->table(
            ['Email', 'Mot de passe', 'Rôle'],
            [
                ['admin@attasabook.com', 'Admin@2024!', 'super-admin'],
                ['demo@attasabook.com',  'Demo@2024!',  'user'],
            ]
        );
    }
}
