{{-- Bandeau de consentement. Le choix est conservé 13 mois (cookie « attasa_consent »), journalisé côté serveur
     (preuve) et, pour un membre connecté, rattaché à son compte pour s'appliquer sur tous ses appareils.
     « Refuser » est aussi simple que « Accepter ». Rouvrir : window.dispatchEvent(new Event('cookie-settings')). --}}
@php $choixCompte = auth()->check() ? auth()->user()->ad_personalization : null; @endphp
<div x-data="cookieConsent(@js($choixCompte), @js(route('cookies.consent')))" x-cloak
     x-on:cookie-settings.window="open=true; details=true"
     x-show="open" role="dialog" aria-modal="false" aria-labelledby="cookie-title"
     class="fixed bottom-0 inset-x-0 z-[60] p-3 sm:p-4" data-cookie-banner>
    <div class="card card-body max-w-3xl mx-auto shadow-2xl">
        <h2 id="cookie-title" class="font-bold mb-1"><x-icon name="cookie" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Vos choix de confidentialité') }}</h2>
        <p class="text-sm text-muted">
            {{ __('Attasa utilise des cookies') }} <strong>{{ __('indispensables') }}</strong> {{ __('(connexion, sécurité, langue, thème) qui ne demandent pas de consentement.
            Avec votre accord, nous utilisons aussi votre genre, votre âge et votre ville pour vous montrer des') }} <strong>{{ __('publicités personnalisées') }}</strong>{{ __('.
            Sans accord, vous voyez quand même des publicités, mais non ciblées.') }} <a href="{{ route('cookies') }}" class="underline">{{ __('En savoir plus') }}</a>
        </p>
        <div x-show="details" x-cloak class="mt-3 space-y-2 text-sm">
            <label class="flex items-start gap-2 opacity-70"><input type="checkbox" checked disabled class="mt-1"> <span><strong>{{ __('Indispensables') }}</strong> {{ __('— toujours actifs.') }}</span></label>
            <label class="flex items-start gap-2"><input type="checkbox" x-model="ads" class="mt-1" data-cookie-ads> <span><strong>{{ __('Publicité personnalisée') }}</strong> {{ __('— ciblage selon mon genre, mon âge et ma ville.') }}</span></label>
        </div>
        <div class="flex flex-wrap gap-2 mt-3">
            <button type="button" class="btn-primary" x-on:click="save(true)" data-cookie-accept>{{ __('Tout accepter') }}</button>
            <button type="button" class="btn-ghost" x-on:click="save(false)" data-cookie-refuse>{{ __('Tout refuser') }}</button>
            <button type="button" class="btn-ghost" x-show="!details" x-on:click="details=true" data-cookie-custom>{{ __('Personnaliser') }}</button>
            <button type="button" class="btn-ghost" x-show="details" x-on:click="save(ads)" data-cookie-save>{{ __('Enregistrer mon choix') }}</button>
        </div>
    </div>
</div>
<script>
function cookieConsent(compte, url) {
    const NOM = 'attasa_consent', VERSION = '{{ \App\Models\CookieConsent::POLICY_VERSION }}';
    const lire = () => { const m = document.cookie.match(new RegExp('(?:^|; )' + NOM + '=([^;]*)')); return m ? decodeURIComponent(m[1]) : null; };
    const ecrire = (ads, visitor) => { document.cookie = NOM + '=' + encodeURIComponent(VERSION + '|ads=' + (ads ? 1 : 0) + '|' + visitor) + '; max-age=' + (60*60*24*395) + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : ''); };
    const visiteur = () => { const a = new Uint8Array(16); crypto.getRandomValues(a); return Array.from(a, x => x.toString(16).padStart(2, '0')).join(''); };
    const envoyer = (ads, visitor) => fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': (document.querySelector('meta[name=csrf-token]') || {}).content || '' }, body: JSON.stringify({ ads, visitor }) });
    return {
        open: false, details: false, ads: false, visitor: null,
        init() {
            const c = lire(), p = c ? c.split('|') : [];
            const valide = p.length === 3 && p[0] === VERSION;          // une nouvelle version du texte redemande le choix
            if (valide) {
                this.ads = p[1] === 'ads=1'; this.visitor = p[2];
                if (compte === null) envoyer(this.ads, this.visitor).catch(() => {});   // choix fait avant la connexion : rattaché au compte
                else if (compte !== this.ads) { this.ads = compte; ecrire(compte, this.visitor); }   // le compte fait foi
                return;
            }
            this.visitor = visiteur();
            if (compte !== null) { this.ads = compte; ecrire(compte, this.visitor); return; }       // choix déjà fait sur un autre appareil
            this.open = true;
        },
        save(ads) {
            this.ads = !!ads;
            ecrire(this.ads, this.visitor);
            this.open = false; this.details = false;
            envoyer(this.ads, this.visitor).catch(() => {});
        },
    };
}
</script>
