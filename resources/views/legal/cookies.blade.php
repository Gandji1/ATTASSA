@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', "Cookies et stockage local")
@section('content')
<div class="max-w-3xl mx-auto px-4 py-8">
    <h1 class="text-3xl font-bold mb-1">{{ __('Cookies et stockage local') }}</h1>
    <p class="text-xs text-muted mb-4">{{ __('Version') }} {{ \App\Models\CookieConsent::POLICY_VERSION }}</p>
    <div class="card card-body text-sm leading-relaxed space-y-4" data-legal="cookies">
        <p class="text-muted">{{ __('Un cookie est un petit fichier enregistré dans votre navigateur.') }} {{ config('app.name') }} {{ __('n\'utilise') }} <strong>{{ __('aucun cookie publicitaire ni de mesure d\'audience tiers') }}</strong> {{ __('et ne charge aucun script d\'un autre site (les polices de caractères sont servies par nos propres serveurs).') }}</p>

        <div>
            <h2 class="font-bold text-base mb-2">{{ __('Indispensables (aucun consentement requis)') }}</h2>
            <div class="overflow-x-auto"><table class="w-full text-left text-xs">
                <thead><tr class="border-b"><th class="py-1 pr-2">{{ __('Nom') }}</th><th class="pr-2">{{ __('Rôle') }}</th><th>{{ __('Durée') }}</th></tr></thead>
                <tbody class="text-muted align-top">
                    <tr class="border-b"><td class="py-1 pr-2"><code>{{ config('session.cookie') }}</code></td><td class="pr-2">{{ __('Maintient votre connexion') }}</td><td>{{ (int) config('session.lifetime') }} {{ __('min d\'inactivité') }}</td></tr>
                    <tr class="border-b"><td class="py-1 pr-2"><code>{{ __('XSRF-TOKEN') }}</code></td><td class="pr-2">{{ __('Protège les formulaires contre les attaques inter-sites') }}</td><td>{{ __('Session') }}</td></tr>
                    <tr class="border-b"><td class="py-1 pr-2"><code>{{ __('remember_web_…') }}</code></td><td class="pr-2">{{ __('« Rester connecté », seulement si vous le demandez') }}</td><td>{{ __('5 ans') }}</td></tr>
                    <tr class="border-b"><td class="py-1 pr-2"><code>{{ __('trusted_device') }}</code></td><td class="pr-2">{{ __('Reconnaît un appareil de confiance pour la double authentification, seulement si vous le demandez') }}</td><td>{{ \App\Models\TrustedDevice::DAYS }} {{ __('jours') }}</td></tr>
                    <tr class="border-b"><td class="py-1 pr-2"><code>{{ __('social_link') }}</code></td><td class="pr-2">{{ __('Sécurise le lien d\'un compte Google/Apple, uniquement pendant cette opération') }}</td><td>{{ __('10 min') }}</td></tr>
                    <tr class="border-b"><td class="py-1 pr-2"><code>{{ __('locale') }}</code></td><td class="pr-2">{{ __('Retient votre langue') }}</td><td>{{ __('1 an') }}</td></tr>
                    <tr class="border-b"><td class="py-1 pr-2"><code>{{ __('attasa_consent') }}</code></td><td class="pr-2">{{ __('Retient votre choix sur cette page') }}</td><td>{{ __('13 mois') }}</td></tr>
                    <tr><td class="py-1 pr-2"><code>{{ __('attasa_theme') }}</code> <span class="text-muted">{{ __('(stockage local)') }}</span></td><td class="pr-2">{{ __('Retient votre thème de couleurs') }}</td><td>{{ __('Jusqu\'à effacement') }}</td></tr>
                </tbody>
            </table></div>
        </div>

        <div>
            <h2 class="font-bold text-base mb-1">{{ __('Avec votre accord : publicité personnalisée') }}</h2>
            <p class="text-muted">{{ __('Quand vous acceptez, les annonceurs peuvent cibler leurs publicités selon le') }} <strong>{{ __('genre, l\'âge et la ville') }}</strong> {{ __('de votre profil. Aucune donnée n\'est transmise à l\'annonceur. Si vous refusez, ou ne répondez pas, vous ne verrez que des publicités non ciblées. Ce choix ne limite l\'accès à aucune fonction.') }}</p>
        </div>

        <div class="border-t pt-3" x-data="{ok:false}" x-init="ok=/(?:^|; )attasa_consent=/.test(document.cookie)">
            <p class="text-muted mb-2">{{ __('Votre choix actuel :') }} <strong x-text="!ok ? 'aucun (publicités non ciblées)' : (document.cookie.includes('ads=1') ? 'publicité personnalisée acceptée' : 'publicité personnalisée refusée')">…</strong></p>
            <button type="button" class="btn-primary" onclick="window.dispatchEvent(new Event('cookie-settings'))" data-open-cookie-settings>{{ __('Modifier mon choix') }}</button>
        </div>
    </div>
</div>
@endsection
