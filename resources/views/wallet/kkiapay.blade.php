@extends('layouts.app')
@section('title', 'Paiement KKiaPay')
@section('content')
<div class="max-w-md mx-auto card card-body text-center space-y-4 my-8">
    <h1 class="text-lg font-bold">{{ __('Recharge de') }} {{ number_format($cfg['amount'], 0, ',', ' ') }} XOF</h1>
    <p class="text-sm text-muted">{{ __('Une fenêtre de paiement sécurisée KKiaPay (Mobile Money ou carte) va s\'ouvrir. Ne fermez pas cette page avant la fin.') }}</p>
    <p id="kk-msg" class="text-sm text-muted" role="status"></p>
    <button id="kk-open" type="button" class="btn-primary w-full py-3">{{ __('Payer') }} {{ number_format($cfg['amount'], 0, ',', ' ') }} XOF</button>
    <a href="{{ route('wallet.index') }}" class="btn-ghost block text-sm">{{ __('Annuler et revenir au portefeuille') }}</a>
</div>
<script src="https://cdn.kkiapay.me/k.js"></script>
<script>
(function () {
    var cfg = @json($cfg);
    var msg = document.getElementById('kk-msg');
    function ouvrir() {
        if (typeof openKkiapayWidget !== 'function') { msg.textContent = 'Le module de paiement ne se charge pas. Vérifiez votre connexion puis réessayez.'; return; }
        openKkiapayWidget({ amount: cfg.amount, key: cfg.key, sandbox: cfg.sandbox, partnerId: cfg.partnerId, name: cfg.name, phone: cfg.phone, theme: cfg.theme, paymentmethod: undefined });
    }
    // Succès : on revient avec l'identifiant KKiaPay ; le serveur le recontrôle chez KKiaPay avant de créditer.
    if (typeof addSuccessListener === 'function') {
        addSuccessListener(function (r) {
            msg.textContent = 'Paiement reçu, vérification en cours…';
            var sep = cfg.return.indexOf('?') === -1 ? '?' : '&';
            window.location = cfg.return + sep + 'transaction_id=' + encodeURIComponent(r.transactionId || (r.data && r.data.transactionId) || '');
        });
    }
    if (typeof addFailedListener === 'function') {
        addFailedListener(function () { msg.textContent = 'Le paiement a échoué ou a été refusé. Vous pouvez réessayer.'; });
    }
    document.getElementById('kk-open').addEventListener('click', ouvrir);
    window.addEventListener('load', function () { setTimeout(ouvrir, 400); });
})();
</script>
@endsection
