<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Sauvegarde nocturne : fichier produit, relisible, rotation. Nécessite pg_dump/pg_restore. */
class SauvegardeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.connections.'.config('database.default').'.driver') !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL requis.');
        }
        $p = new Process(['pg_dump', '--version']);
        $p->run();
        if (! $p->isSuccessful()) {
            $this->markTestSkipped('pg_dump absent.');
        }
    }

    public function test_la_sauvegarde_est_ecrite_relisible_et_la_rotation_garde_les_plus_recentes(): void
    {
        Storage::fake('local');
        // Trois anciennes sauvegardes factices, la plus ancienne doit disparaître avec --keep=3.
        foreach (['20240101-000000', '20240102-000000', '20240103-000000'] as $d) {
            Storage::disk('local')->put("backups/db/attasa-{$d}.dump", 'ancienne');
        }

        $this->artisan('db:backup', ['--disk' => 'local', '--keep' => 3])->assertExitCode(0);

        $files = collect(Storage::disk('local')->files('backups/db'))->sort()->values();
        $this->assertCount(3, $files);
        $this->assertStringNotContainsString('20240101', $files->implode(','));
        $nouvelle = $files->last();
        $this->assertGreaterThan(500, Storage::disk('local')->size($nouvelle));

        // Le fichier se relit et contient les tables de l'application.
        $p = new Process(['pg_restore', '--list', Storage::disk('local')->path($nouvelle)]);
        $p->run();
        $this->assertTrue($p->isSuccessful());
        $this->assertStringContainsString(' TABLE public users ', $p->getOutput());
        $this->assertStringContainsString(' TABLE public wallet_transactions ', $p->getOutput());
    }

    public function test_une_connexion_impossible_echoue_sans_rien_ecrire(): void
    {
        Storage::fake('local');
        config(['database.connections.'.config('database.default').'.database' => 'base_inexistante_xyz']);

        $this->artisan('db:backup', ['--disk' => 'local'])->assertExitCode(1);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_la_commande_est_planifiee_chaque_nuit(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
        $e = $events->first(fn ($e) => str_contains($e->command, 'db:backup'));
        $this->assertNotNull($e);
        $this->assertSame('15 2 * * *', $e->expression);
    }
}
