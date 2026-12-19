<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\WordFilterService;
use Illuminate\Http\Request;

class AdminSettingsController extends Controller
{
    public function index()
    {
        $settings = Setting::orderBy('group')->orderBy('key')->get()->groupBy('group');
        return view('admin.settings.index', compact('settings'));
    }

    public function update(Request $request)
    {
        $settings = $request->validate(['settings' => 'required|array','settings.*' => 'nullable']);
        $known = Setting::whereIn('key', array_keys($settings['settings']))->get()->keyBy('key');
        $changed = [];
        foreach ($settings['settings'] as $key => $value) {
            $row = $known->get($key);
            if (!$row) continue;                                   // clé inconnue : ignorée
            if ($key === 'banned_words') {                         // saisie « un mot par ligne » → liste JSON propre
                $liste = WordFilterService::normalise(preg_split('/[\r\n,;]+/', (string) $value) ?: []);
                $value = json_encode($liste, JSON_UNESCAPED_UNICODE);
            }
            if ($key === 'word_filter_mode' && !in_array($value, [WordFilterService::MODE_MASK, WordFilterService::MODE_REJECT, WordFilterService::MODE_OFF], true)) continue;
            if ((string) $row->value !== (string) $value) $changed[$key] = preg_match('/secret|password|token|key$|api/i', $key) ? '[modifié]' : ['from' => $row->value, 'to' => $value];
            $row->update(['value' => is_array($value) ? json_encode($value) : $value]);
        }
        if ($changed) \App\Support\Audit::log('settings_update', null, ['changes' => $changed]);
        return response()->json(['success' => true]);
    }
}
