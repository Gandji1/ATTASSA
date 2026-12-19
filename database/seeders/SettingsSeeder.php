<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Setting;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key'=>'site_name',               'value'=>'Attasa Book',         'type'=>'string', 'group'=>'general', 'label'=>'Nom du site'],
            ['key'=>'site_description',        'value'=>'Réseau social complet','type'=>'string','group'=>'general', 'label'=>'Description'],
            ['key'=>'maintenance_mode',         'value'=>'0',                   'type'=>'boolean','group'=>'general', 'label'=>'Mode maintenance'],
            ['key'=>'allow_register',           'value'=>'1',                   'type'=>'boolean','group'=>'general', 'label'=>'Inscription ouverte'],
            ['key'=>'require_email_verification','value'=>'0',                  'type'=>'boolean','group'=>'general', 'label'=>'Vérification email'],
            ['key'=>'max_image_size_mb',        'value'=>'10',                  'type'=>'integer','group'=>'media',   'label'=>'Taille max image (Mo)'],
            ['key'=>'max_video_size_mb',        'value'=>'500',                 'type'=>'integer','group'=>'media',   'label'=>'Taille max vidéo (Mo)'],
            ['key'=>'max_files_per_post',       'value'=>'10',                  'type'=>'integer','group'=>'media',   'label'=>'Fichiers max par post'],
            ['key'=>'currency',                 'value'=>'XOF',                 'type'=>'string', 'group'=>'money',   'label'=>'Devise'],
            ['key'=>'currency_symbol',          'value'=>'FCFA',                'type'=>'string', 'group'=>'money',   'label'=>'Symbole devise'],
            ['key'=>'min_ad_budget',            'value'=>'1000',                'type'=>'integer','group'=>'money',   'label'=>'Budget pub minimum'],
            ['key'=>'wallet_transfer_fee_pct',  'value'=>'1.5',                 'type'=>'string', 'group'=>'money',   'label'=>'Commission transfert (%)'],
            ['key'=>'lives_enabled',            'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Lives activés'],
            ['key'=>'stories_enabled',          'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Stories activées'],
            ['key'=>'reels_enabled',            'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Reels activés'],
            ['key'=>'marketplace_enabled',      'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Marketplace activée'],
            ['key'=>'jobs_enabled',             'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Offres d\'emploi'],
            ['key'=>'ads_enabled',              'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Publicités activées'],
            ['key'=>'wallet_enabled',           'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Portefeuille activé'],
            ['key'=>'creator_program_enabled',  'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Programme créateur'],
            ['key'=>'watch_enabled',            'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Watch activé'],
            ['key'=>'rooms_enabled',            'value'=>'1',                   'type'=>'boolean','group'=>'features','label'=>'Rooms activées'],
            ['key'=>'word_filter_mode',         'value'=>'mask',                'type'=>'string', 'group'=>'moderation','label'=>'Filtre de mots interdits (mask = masquer, reject = refuser, off = désactivé)'],
            ['key'=>'banned_words',             'value'=>'[]',                  'type'=>'json',   'group'=>'moderation','label'=>'Mots interdits'],
        ];

        foreach ($settings as $s) {
            // Les libellés/groupes se mettent à jour, mais jamais la valeur choisie par un administrateur
            $row = Setting::firstOrNew(['key' => $s['key']]);
            $row->fill(array_diff_key($s, $row->exists ? ['value' => 1] : []))->save();
        }

        $this->command->info('✅ Paramètres créés ('.count($settings).')');
    }
}
