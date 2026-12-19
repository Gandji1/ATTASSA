<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Disque et URL des médias : local par défaut, stockage objet (S3, R2) en production. */
class MediaHelpersTest extends TestCase
{
    public function test_le_disque_media_est_local_par_defaut(): void
    {
        $this->assertSame('public', media_disk());
        $this->assertSame('local', private_disk());
    }

    public function test_une_url_complete_est_renvoyee_telle_quelle(): void
    {
        $this->assertSame('https://exemple.test/a.jpg', media_url('https://exemple.test/a.jpg'));
    }

    public function test_un_chemin_vide_n_a_pas_d_url(): void
    {
        $this->assertNull(media_url(null));
        $this->assertNull(media_url(''));
    }

    public function test_sur_le_disque_local_l_url_passe_par_le_dossier_storage_du_site(): void
    {
        $this->assertSame(url('storage/avatars/a.jpg'), media_url('avatars/a.jpg'));
        $this->assertSame(url('storage/avatars/a.jpg'), media_url('/avatars/a.jpg'));
    }

    public function test_sur_s3_l_url_est_celle_du_domaine_public_du_bucket(): void
    {
        config([
            'filesystems.media' => 's3',
            'filesystems.disks.s3.url' => 'https://media.attasabook.test',
            'filesystems.disks.s3.key' => 'k',
            'filesystems.disks.s3.secret' => 's',
            'filesystems.disks.s3.region' => 'auto',
            'filesystems.disks.s3.bucket' => 'media',
            'filesystems.disks.s3.endpoint' => 'https://compte.r2.cloudflarestorage.com',
        ]);
        Storage::forgetDisk('s3');

        $this->assertSame('https://media.attasabook.test/avatars/a.jpg', media_url('avatars/a.jpg'));
    }
}
