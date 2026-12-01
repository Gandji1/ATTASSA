<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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
        foreach ($settings['settings'] as $key => $value) {
            Setting::where('key', $key)->update(['value' => $value]);
        }
        // Le cache fichier (defaut de XAMPP) ne gere pas les tags : Cache::tags()
        // levait une BadMethodCallException et toute sauvegarde echouait en 500.
        $store = Cache::getStore();
        if ($store instanceof \Illuminate\Cache\TaggableStore) {
            Cache::tags(['settings'])->flush();
        } else {
            foreach (array_keys($settings['settings']) as $key) {
                Cache::forget('setting.'.$key);
            }
        }
        return response()->json(['success' => true]);
    }

    public function broadcastAnnouncement(Request $request)
    {
        $request->validate(['title'=>'required|string|max:100','content'=>'required|string|max:1000','type'=>'in:info,warning,danger']);
        \App\Models\SystemAnnouncement::create([
            'title'      => $request->title,
            'content'    => $request->content,
            'type'       => $request->type ?? 'info',
            'is_active'  => true,
            'created_by' => auth()->id(),
        ]);
        return response()->json(['success' => true]);
    }
}
