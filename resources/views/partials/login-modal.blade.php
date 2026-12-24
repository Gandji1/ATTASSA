{{-- Invitation à se connecter : ouverte quand un visiteur sans compte veut agir (réagir, commenter, enregistrer…). --}}
<div x-data x-show="$store.login.open" x-cloak class="modal-backdrop" style="z-index:9998" role="dialog" aria-modal="true" aria-labelledby="login-modal-title"
     @keydown.escape.window="$store.login.open=false" @click.self="$store.login.open=false">
    <div class="modal modal-sm text-center" @click.outside="$store.login.open=false">
        <div class="modal-body space-y-4 py-7">
            <div class="text-4xl"><x-icon name="lock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
            <div>
                <h2 id="login-modal-title" class="text-lg font-bold">{{ __('Rejoignez') }} {{ config('app.name') }}</h2>
                <p class="text-sm text-muted mt-1">
                    <span x-show="$store.login.action" x-text="'Pour ' + $store.login.action + ', connectez-vous ou créez un compte gratuit.'"></span>
                    <span x-show="!$store.login.action">{{ __('Connectez-vous ou créez un compte gratuit pour participer.') }}</span>
                </p>
            </div>
            <div class="space-y-2">
                <a :href="'{{ route('auth.register') }}?next=' + $store.login.next" class="btn btn-primary w-full">{{ __('Créer un compte gratuit') }}</a>
                <a :href="'{{ route('auth.login') }}?next=' + $store.login.next" class="btn btn-ghost w-full">{{ __('J\'ai déjà un compte') }}</a>
            </div>
            <button type="button" class="text-xs text-muted hover:underline" @click="$store.login.open=false">{{ __('Continuer à parcourir') }}</button>
        </div>
    </div>
</div>
