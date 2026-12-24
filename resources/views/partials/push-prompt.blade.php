{{-- Invitation à activer les notifications sur cet appareil (messages, mentions, publications des amis).
     Sans clés VAPID côté serveur, rien n'est proposé. Réapparaît au plus tous les 7 jours si l'on répond « Plus tard ». --}}
@if(\App\Services\PushService::configured())
<div x-data x-init="$store.push.init(@js(config('webpush.public_key')))" x-cloak>
    <div x-show="$store.push.show" x-transition
         class="js-invite-bas fixed z-[85] left-3 right-3 bottom-[calc(env(safe-area-inset-bottom)+4.5rem)] lg:left-auto lg:right-6 lg:bottom-6 lg:w-96 card shadow-2xl border border-orange-200"
         role="dialog" aria-label="{{ __('Activer les notifications') }}" data-push-prompt>
        <div class="p-4 flex gap-3 items-start">
            <span class="text-3xl shrink-0" aria-hidden="true"><x-icon name="bell" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
            <div class="min-w-0 flex-1">
                <p class="font-bold leading-tight">{{ __('Ne ratez plus rien') }}</p>
                <p class="text-xs text-muted mt-0.5">{{ __('Recevez une alerte pour vos messages, quand on vous mentionne et quand vos amis publient — même quand l\'application est fermée.') }}</p>
                <div class="flex items-center gap-2 mt-3">
                    <button type="button" class="btn-primary btn-sm" :disabled="$store.push.busy" @click="$store.push.enable()" data-push-enable>{{ __('Activer') }}</button>
                    <button type="button" class="text-xs text-muted ml-auto hover:underline" @click="$store.push.later()">{{ __('Plus tard') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endif
