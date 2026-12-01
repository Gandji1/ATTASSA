<?php
namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PaymentMethodController extends Controller
{
    public function index()
    {
        $methods = Auth::user()->paymentMethods()->get();
        return view('wallet.payment-methods', compact('methods'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'type'     => 'required|in:card,mobile_money,bank_account',
            'provider' => 'nullable|string|max:50',
            'phone'    => 'nullable|string|max:20',
            'name'     => 'nullable|string|max:100',
            'token'    => 'nullable|string',
            'last_four'=> 'nullable|string|size:4',
            'brand'    => 'nullable|string|max:20',
        ]);

        $method = Auth::user()->paymentMethods()->create($request->validated());

        // Si c'est le premier, le définir par défaut
        if (Auth::user()->paymentMethods()->count() === 1) {
            $method->update(['is_default' => true]);
        }

        return response()->json($method, 201);
    }

    public function setDefault(PaymentMethod $method)
    {
        abort_unless($method->user_id === Auth::id(), 403);
        Auth::user()->paymentMethods()->update(['is_default' => false]);
        $method->update(['is_default' => true]);
        return response()->json(['success' => true]);
    }

    public function destroy(PaymentMethod $method)
    {
        abort_unless($method->user_id === Auth::id(), 403);
        abort_if($method->is_default && Auth::user()->paymentMethods()->count() > 1, 400, 'Impossible de supprimer la méthode par défaut.');
        $method->delete();
        return response()->json(['deleted' => true]);
    }
}
