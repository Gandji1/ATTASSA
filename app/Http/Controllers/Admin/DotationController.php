<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Wallet;
use App\Services\Dotation;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Montant offert aux nouveaux inscrits : réglable à tout moment, 0 pour ne plus rien donner. */
class DotationController extends Controller
{
    public function index(Dotation $dotation)
    {
        return view('admin.dotation.index', [
            'montant' => $dotation->montant(),
            'membres' => DB::table('welcome_bonuses')->count(),
            'distribue' => (float) DB::table('welcome_bonuses')->sum('amount'),
            'detenu' => (float) Wallet::sum('dotation_balance'),
        ]);
    }

    public function update(Request $request, Dotation $dotation)
    {
        $data = $request->validate(['amount' => 'required|integer|min:0|max:100000'], [], ['amount' => 'montant']);
        $avant = $dotation->montant();
        Setting::set(Dotation::REGLAGE, (string) (int) $data['amount']);
        Audit::log('welcome_bonus_update', null, ['avant' => $avant, 'apres' => (int) $data['amount']]);

        return back()->with('success', (int) $data['amount'] > 0
            ? 'Les prochains inscrits recevront '.number_format((int) $data['amount'], 0, ',', ' ').' XOF.'
            : 'La dotation est arrêtée : les prochains inscrits ne recevront rien.');
    }
}
