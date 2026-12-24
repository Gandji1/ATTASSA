{{-- Proposition d'activer l'économie de données, pour les comptes ouverts avant que ce mode existe.
     Le mégaoctet coûte cher dans la zone : on le propose une fois, et « Plus tard » le remet à sept jours.
     Un nouveau compte démarre déjà en mode économie, il ne voit donc jamais ce bandeau. --}}
@auth
@if(! auth()->user()->data_saver)
<div x-data="{
        montre: false,
        occupe: false,
        init() {
            const quand = Number(localStorage.getItem('attasaEconomiePlusTard') || 0);
            if (Date.now() - quand < 7 * 24 * 3600 * 1000) return;
            // Une seule invitation à la fois en bas de l'écran : on laisse passer celle de l'installation
            // ou des notifications, et on revient après.
            setTimeout(() => {
                const occupe = [...document.querySelectorAll('.js-invite-bas')].some((e) => e.offsetParent !== null);
                this.montre = ! occupe;
            }, 6000);
        },
        plusTard() { try { localStorage.setItem('attasaEconomiePlusTard', String(Date.now())); } catch {} this.montre = false; },
        async activer() {
            this.occupe = true;
            try {
                await fetch('{{ route('economie-donnees') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ actif: 1 }),
                });
                location.reload();
            } catch { this.occupe = false; }
        },
     }" x-cloak>
    <div x-show="montre" x-transition
         class="fixed z-[84] left-3 right-3 bottom-[calc(env(safe-area-inset-bottom)+4.5rem)] lg:left-auto lg:right-6 lg:bottom-6 lg:w-96 card shadow-2xl border border-orange-200"
         role="dialog" aria-label="{{ __('Économiser vos données') }}" data-economie-prompt>
        <div class="p-4 flex gap-3 items-start">
            <span class="shrink-0 text-orange-500" aria-hidden="true"><x-icon name="radio" class="w-7 h-7" /></span>
            <div class="min-w-0 flex-1">
                <p class="font-bold leading-tight">{{ __('Économisez votre forfait Internet') }}</p>
                <p class="text-xs text-muted mt-0.5">{{ __('Les vidéos ne démarrent plus toutes seules, les photos arrivent en version légère et rien n\'est téléchargé en avance. Vous gardez tout Attasa, en consommant beaucoup moins.') }}</p>
                <div class="flex items-center gap-2 mt-3">
                    <button type="button" class="btn-primary btn-sm" :disabled="occupe" @click="activer()" data-economie-activer>{{ __('Activer') }}</button>
                    <button type="button" class="text-xs text-muted ml-auto hover:underline" @click="plusTard()">{{ __('Plus tard') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endif
@endauth
