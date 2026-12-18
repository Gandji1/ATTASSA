<?php
namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Moyens de réception des retraits : Mobile Money ou compte bancaire.
 * Aucune donnée de carte n'est jamais saisie ni conservée ici : les cartes ne servent qu'à la recharge, sur la page CinetPay.
 */
class PaymentMethodController extends Controller
{
    public function index()
    {
        $methods = Auth::user()->paymentMethods()->orderByDesc('is_default')->orderBy('id')->get();
        return view('wallet.payment-methods', ['methods' => $methods, 'providers' => config('monetization.withdrawal.mobile_money_providers')]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $max  = (int) config('monetization.withdrawal.max_methods');
        abort_if($user->paymentMethods()->count() >= $max, 422, "Vous pouvez enregistrer {$max} moyens de paiement au maximum. Supprimez-en un d'abord.");

        $type = $request->input('type');
        $data = match ($type) {
            'mobile_money' => $request->validate([
                'type'     => 'required|in:mobile_money,bank',
                'provider' => ['required', Rule::in(array_keys(config('monetization.withdrawal.mobile_money_providers')))],
                'phone'    => ['required', 'regex:/^\+?[0-9][0-9 .\-]{6,18}$/'],
                'name'     => 'nullable|string|max:100',
            ], ['phone.regex' => 'Numéro de téléphone invalide.']),
            'bank' => $request->validate([
                'type'           => 'required|in:mobile_money,bank',
                'provider'       => 'required|string|min:2|max:30',
                'name'           => 'required|string|min:2|max:100',
                'account_number' => ['required', 'regex:/^[A-Za-z0-9 \-]{8,40}$/'],
            ], ['account_number.regex' => 'Numéro de compte invalide (8 à 40 caractères : lettres, chiffres, espaces).']),
            default => abort(422, 'Type de moyen de paiement non pris en charge.'),
        };

        if ($type === 'mobile_money') {
            $data['phone'] = preg_replace('/[ .\-]/', '', $data['phone']);
            abort_if(strlen(ltrim($data['phone'], '+')) < 8 || strlen(ltrim($data['phone'], '+')) > 15, 422, 'Numéro de téléphone invalide.');
            $doublon = $user->paymentMethods()->where('type', 'mobile_money')->where('provider', $data['provider'])->where('phone', $data['phone'])->exists();
        } else {
            $data['account_number'] = strtoupper(preg_replace('/[ \-]/', '', $data['account_number']));
            // Le numéro est chiffré en base : la comparaison se fait en mémoire.
            $doublon = $user->paymentMethods()->where('type', 'bank')->get()->contains(fn ($m) => $m->account_number === $data['account_number']);
        }
        abort_if($doublon, 422, 'Ce moyen de paiement est déjà enregistré.');

        $method = DB::transaction(function () use ($user, $data) {
            $method = $user->paymentMethods()->create($data);
            if ($user->paymentMethods()->count() === 1) {
                $method->update(['is_default' => true]);
            }
            return $method->fresh();
        });

        return response()->json($method, 201);
    }

    public function setDefault(PaymentMethod $method)
    {
        abort_unless($method->user_id === Auth::id(), 403);
        DB::transaction(function () use ($method) {
            Auth::user()->paymentMethods()->update(['is_default' => false]);
            $method->update(['is_default' => true]);
        });
        return response()->json(['success' => true]);
    }

    public function destroy(PaymentMethod $method)
    {
        abort_unless($method->user_id === Auth::id(), 403);
        abort_if($method->is_default && Auth::user()->paymentMethods()->count() > 1, 422, 'Choisissez d\'abord une autre méthode par défaut avant de supprimer celle-ci.');
        abort_if($method->withdrawalRequests()->where('status', 'pending')->exists(), 422, 'Un retrait vers ce moyen de paiement est en cours de traitement.');
        $method->delete();
        return response()->json(['deleted' => true]);
    }
}
