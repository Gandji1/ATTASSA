<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,
            SettingsSeeder::class,
            AdminUserSeeder::class,
        ]);

        // Données de démonstration (optionnel — uniquement en développement)
        if (app()->environment(['local','staging'])) {
            $this->call([DemoDataSeeder::class]);
        }
    }
}
