<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\SiteConfig;
use App\Services\WordFilterService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminSettingsController extends Controller
{
    /** Réglages simples (table settings) : clé → règle de validation. Toute autre clé est ignorée. */
    private const RULES = [
        'site_name'                 => 'required|string|min:2|max:60',
        'maintenance_mode'          => 'in:0,1',
        'maintenance_message'       => 'nullable|string|max:500',
        'allow_register'            => 'in:0,1',
        'require_email_verification' => 'in:0,1',
        'max_image_size_mb'         => 'integer|min:1|max:50',
        'max_video_size_mb'         => 'integer|min:5|max:1000',
        'max_files_per_post'        => 'integer|min:1|max:20',
        'word_filter_mode'          => 'in:mask,reject,off',
        'banned_words'              => 'nullable|string|max:20000',
        'lives_enabled' => 'in:0,1', 'stories_enabled' => 'in:0,1', 'reels_enabled' => 'in:0,1', 'watch_enabled' => 'in:0,1',
        'rooms_enabled' => 'in:0,1', 'games_enabled' => 'in:0,1', 'marketplace_enabled' => 'in:0,1', 'jobs_enabled' => 'in:0,1',
        'ads_enabled' => 'in:0,1', 'wallet_enabled' => 'in:0,1', 'creator_program_enabled' => 'in:0,1',
        'welcome_message_enabled'   => 'in:0,1',
        'welcome_message'           => 'nullable|string|max:2000',
        'best_member_enabled'       => 'in:0,1',
        'best_member_day'           => 'integer|min:1|max:7',
        'best_member_hour'          => 'integer|min:0|max:23',
        'best_member_duration'      => 'integer|min:1|max:72',
    ];

    public function index()
    {
        $values = Setting::whereIn('key', array_keys(self::RULES))->pluck('value', 'key')->all();
        $config = SiteConfig::current();
        $defaults = SiteConfig::defaults();
        $recent = ActivityLog::with('user:id,first_name,last_name,username')->where('action', 'admin_settings_update')->latest()->limit(8)->get();
        $meilleur = \App\Models\Distinction::with('user')->latest('visible_from')->first();
        return view('admin.settings.index', compact('values', 'config', 'defaults', 'recent', 'meilleur'));
    }

    public function update(Request $request)
    {
        $input = (array) $request->input('settings', []);
        $configIn = (array) $request->input('config', []);
        if (! $input && ! $configIn) return response()->json(['message' => 'Aucun réglage reçu.'], 422);

        // Validation champ par champ ; clés inconnues ignorées. Les anciennes valeurs invalides d'un mode de filtre sont ignorées sans erreur.
        $input = array_intersect_key($input, self::RULES);
        if (isset($input['word_filter_mode']) && ! in_array($input['word_filter_mode'], ['mask', 'reject', 'off'], true)) unset($input['word_filter_mode']);
        $rules = array_intersect_key(self::RULES, $input);
        $configIn = array_intersect_key($configIn, SiteConfig::CATALOG);
        $configRules = array_intersect_key(SiteConfig::rules(), array_flip(array_map(fn ($k) => 'config.'.$k, array_keys($configIn))));

        $data = ['settings' => $input, 'config' => $configIn];
        $validator = Validator::make($data, collect($rules)->mapWithKeys(fn ($r, $k) => ['settings.'.$k => $r])->all() + $configRules, [], $this->attributes());
        $validator->after(function ($v) use ($configIn) {
            $c = $configIn + SiteConfig::current();
            if ($c['topup_min'] > $c['topup_max']) $v->errors()->add('config.topup_min', 'La recharge minimum dépasse la recharge maximum.');
            if ($c['transfer_min'] > $c['transfer_max']) $v->errors()->add('config.transfer_min', 'L\'envoi minimum dépasse l\'envoi maximum.');
        });
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $changed = [];
        $known = Setting::whereIn('key', array_keys($input))->get()->keyBy('key');
        foreach ($input as $key => $value) {
            $row = $known->get($key);
            if (! $row) continue;                                   // réglage non créé par le seeder : ignoré
            if ($key === 'banned_words') {                         // saisie « un mot par ligne » → liste JSON propre
                $value = json_encode(WordFilterService::normalise(preg_split('/[\r\n,;]+/', (string) $value) ?: []), JSON_UNESCAPED_UNICODE);
            }
            $value = trim((string) $value);
            if ((string) $row->value !== $value) {
                $changed[$key] = ['from' => $row->value, 'to' => $value];
                $row->update(['value' => $value]);
            }
        }

        if ($configIn) {
            $before = SiteConfig::current();
            $cast = [];
            foreach ($configIn as $k => $v) $cast[$k] = SiteConfig::cast(SiteConfig::CATALOG[$k][3], $v);
            $after = array_replace($before, $cast);
            foreach ($after as $k => $v) if ($before[$k] !== $v) $changed['config.'.$k] = ['from' => $before[$k], 'to' => $v];
            SiteConfig::save($after);
        }

        if ($changed) Audit::log('settings_update', null, ['changes' => $changed]);
        return response()->json(['success' => true, 'changed' => array_keys($changed)]);
    }

    /** Remet tous les réglages d'exploitation d'une section à leur valeur par défaut. */
    public function reset(Request $request)
    {
        $section = (string) $request->input('section');
        abort_unless(isset(SiteConfig::SECTIONS[$section]), 422, 'Section inconnue.');
        $before = SiteConfig::current();
        $defaults = SiteConfig::defaults();
        $after = $before;
        foreach (SiteConfig::CATALOG as $k => $def) if ($def[0] === $section) $after[$k] = $defaults[$k];
        SiteConfig::save($after);
        $changed = [];
        foreach ($after as $k => $v) if ($before[$k] !== $v) $changed['config.'.$k] = ['from' => $before[$k], 'to' => $v];
        if ($changed) Audit::log('settings_update', null, ['changes' => $changed, 'reset' => $section]);
        return response()->json(['success' => true]);
    }

    private function attributes(): array
    {
        $a = ['settings.site_name' => 'nom du site', 'settings.max_image_size_mb' => 'taille maximale d\'une image', 'settings.max_video_size_mb' => 'taille maximale d\'une vidéo',
              'settings.max_files_per_post' => 'nombre de fichiers par publication', 'settings.maintenance_message' => 'message de maintenance',
              'settings.welcome_message' => 'message de bienvenue', 'settings.best_member_day' => 'jour de parution',
              'settings.best_member_hour' => 'heure de parution', 'settings.best_member_duration' => 'durée d\'affichage'];
        foreach (SiteConfig::CATALOG as $k => $def) $a['config.'.$k] = mb_strtolower($def[1]);
        return $a;
    }
}
