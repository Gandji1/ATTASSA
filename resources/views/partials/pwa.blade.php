{{-- Bandeau d'installation (Android/ordinateur : bouton « Installer » ; iPhone/iPad : mode d'emploi) + indicateur hors ligne --}}
@php
    // Fichiers de l'application réellement disponibles (la page /installer annonce les autres « bientôt »)
    $liensInstall = [];
    foreach (array_keys(\App\Http\Controllers\InstallerController::available()) as $pf) $liensInstall[$pf] = route('installer.download', $pf);
@endphp
<div x-data x-cloak x-init="$store.pwa.setLinks(@js($liensInstall)); $store.pwa.setApp(@js(['package' => config('installers.android.package'), 'version' => config('installers.android.version_code')]))">
    <div x-show="$store.pwa.offline" x-transition x-effect="if($store.pwa.offline) $store.offline.refresh()" class="fixed top-0 inset-x-0 z-[90] bg-gray-900 text-white text-center text-xs font-semibold py-1.5" role="status">
        <span x-text="$store.offline.enabled
            ? ($store.offline.minutesLeft !== null ? 'Hors ligne — vous consultez le contenu enregistré (encore ' + ($store.offline.minutesLeft >= 1440 ? Math.floor($store.offline.minutesLeft / 1440) + ' j' : $store.offline.minutesLeft + ' min') + ' sur cette page).' : 'Hors ligne — vous consultez le contenu enregistré ; publier, aimer ou commenter nécessite une connexion.')
            : 'Vous êtes hors ligne — certaines fonctions sont indisponibles.'"></span>
    </div>

    {{-- Déjà l'application Android, mais une version plus récente est en ligne : on propose la mise à jour, rien d'autre. --}}
    <div x-show="$store.pwa.updateAvailable" x-transition
         class="js-invite-bas fixed z-[80] left-3 right-3 bottom-[calc(env(safe-area-inset-bottom)+4.5rem)] lg:left-auto lg:right-6 lg:bottom-6 lg:w-96 card shadow-2xl border border-orange-200"
         role="dialog" aria-label="{{ __('Mise à jour disponible') }}">
        <div class="p-4 flex gap-3 items-start">
            <img src="/icons/favicon-48.png" alt="" width="48" height="48" loading="lazy" decoding="async" class="w-12 h-12 rounded-xl shrink-0">
            <div class="min-w-0 flex-1">
                <p class="font-bold leading-tight">{{ __('Mise à jour disponible') }}</p>
                <p class="text-xs text-muted mt-0.5" x-show="! $store.pwa.majLancee">{{ __('Une version plus récente de l\'application est prête. Le téléchargement est léger et vos données restent en place.') }}</p>
                <p class="text-xs text-muted mt-0.5" x-show="$store.pwa.majLancee" x-cloak data-maj-suite>{{ __('À la fin du téléchargement, touchez « Ouvrir » puis « Mettre à jour ». La première fois, Android peut demander d\'autoriser l\'installation : acceptez. Ne désinstallez pas l\'application.') }}</p>
                <div class="flex items-center gap-2 mt-3">
                    <a :href="$store.pwa.links.android" class="btn-primary btn-sm" @click="$store.pwa.majLancee = true" data-maj-app data-install-download data-no-progress>{{ __('Mettre à jour') }}</a>
                    <button type="button" class="text-xs text-muted ml-auto hover:underline" @click="$store.pwa.plusTardMaj()">{{ __('Plus tard') }}</button>
                </div>
            </div>
        </div>
    </div>

    <div x-show="$store.pwa.showBanner" x-transition
         class="js-invite-bas fixed z-[80] left-3 right-3 bottom-[calc(env(safe-area-inset-bottom)+4.5rem)] lg:left-auto lg:right-6 lg:bottom-6 lg:w-96 card shadow-2xl border border-orange-200"
         role="dialog" aria-label="{{ __('Installer l\'application') }}">
        <div class="p-4 flex gap-3 items-start">
            <img src="/icons/favicon-48.png" alt="" width="48" height="48" loading="lazy" decoding="async" class="w-12 h-12 rounded-xl shrink-0">
            <div class="min-w-0 flex-1">
                <p class="font-bold leading-tight">{{ __('Installez') }} {{ config('app.name') }}</p>
                <template x-if="$store.pwa.canPrompt">
                    <p class="text-xs text-muted mt-0.5">{{ __('Accès direct depuis votre écran d\'accueil, plein écran, lives et notifications.') }}</p>
                </template>
                <template x-if="!$store.pwa.canPrompt && !$store.pwa.safariIos">
                    <p class="text-xs text-muted mt-0.5" x-text="$store.pwa.dlUrl ? 'Téléchargez l\'application ' + $store.pwa.osLabel + ' : plein écran, lives et notifications.' : 'Ajoutez l\'application à votre appareil : accès direct, plein écran, lives.'"></p>
                </template>
                <template x-if="!$store.pwa.canPrompt && $store.pwa.safariIos">
                    <p class="text-xs text-muted mt-0.5">{{ __('Touchez') }} <strong>{{ __('Partager') }}</strong> <span aria-hidden="true">⬆️</span> {{ __('puis') }} <strong>{{ __('« Sur l\'écran d\'accueil »') }}</strong>.</p>
                </template>
                <div class="flex items-center gap-2 mt-3">
                    <button type="button" class="btn-primary btn-sm" x-show="$store.pwa.canPrompt" @click="$store.pwa.install()">{{ __('Installer') }}</button>
                    <a x-show="!$store.pwa.canPrompt && $store.pwa.dlUrl" :href="$store.pwa.dlUrl" class="btn-primary btn-sm" data-install-download data-no-progress>{{ __('Télécharger') }}</a>
                    <a href="{{ route('installer') }}" class="btn-ghost btn-sm">{{ __('Toutes les options') }}</a>
                    <button type="button" class="text-xs text-muted ml-auto hover:underline" @click="$store.pwa.dismiss()">{{ __('Plus tard') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
