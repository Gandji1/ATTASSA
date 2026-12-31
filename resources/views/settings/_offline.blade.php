{{-- Réglages du mode hors ligne : géré par le magasin Alpine « offline » (resources/js/offline.js) --}}
<div class="card card-body space-y-5" data-offline-settings x-data x-init="$store.offline.refresh()">
    <div>
        <h2 class="text-lg font-bold">{{ __('Mode hors ligne') }}</h2>
        <p class="text-sm text-muted mt-1">{{ __('Quand vous êtes connecté,') }} {{ config('app.name') }} {{ __('garde sur cet appareil les publications, images et vidéos que vous avez consultées. Ce que vous avez réellement vu (page ouverte, image affichée, vidéo lancée) reste disponible sans réseau pendant') }} <strong>{{ __('7 jours') }}</strong> {{ __('(le délai repart à chaque vue) ; ce qui est seulement préchargé en avance reste 1 heure. Les nouvelles publications, elles, demandent une connexion.') }}</p>
    </div>

    <template x-if="!$store.offline.supported">
        <p class="alert alert-error text-sm">{{ __('Ce navigateur ne permet pas le mode hors ligne.') }}</p>
    </template>

    <template x-if="$store.offline.supported">
        <div class="space-y-5">
            <div class="flex items-center justify-between gap-4">
                <span><span class="font-medium block">{{ __('Activer le mode hors ligne') }}</span><span class="text-xs text-muted">{{ __('Désactivé : rien n\'est conservé et tout ce qui l\'était est effacé.') }}</span></span>
                <label class="toggle w-12 flex-shrink-0">
                    <input type="checkbox" data-offline-toggle aria-label="{{ __('Activer le mode hors ligne') }}" :checked="$store.offline.enabled" @change="$store.offline.setEnabled($event.target.checked)">
                    <div class="toggle-track"></div><div class="toggle-thumb"></div>
                </label>
            </div>

            <div x-show="$store.offline.enabled" class="space-y-5">
                <div>
                    <label class="font-medium block mb-1" for="offline-videos">{{ __('Vidéos à garder') }}</label>
                    <select id="offline-videos" class="input-field" :value="$store.offline.videos" @change="$store.offline.setVideos($event.target.value)">
                        <option value="wifi">{{ __('Celles que je regarde, et préparer les nouvelles en Wi-Fi (recommandé)') }}</option>
                        <option value="always">{{ __('Celles que je regarde, et préparer les nouvelles tout le temps (consomme des données mobiles)') }}</option>
                        <option value="never">{{ __('Ne garder aucune vidéo') }}</option>
                    </select>
                    <p class="text-xs text-muted mt-1">{{ __('Les images et les vidéos que vous regardez sont gardées au passage, sans consommer de données en plus. Une vidéo de plus de 150 Mo n\'est pas conservée ; si la place manque, le préchargé part en premier, puis le plus ancien.') }}</p>
                </div>

                <div class="grid grid-cols-3 gap-3 text-center">
                    <div class="rounded-xl p-3" style="background:var(--c-hover)"><div class="text-xl font-bold" x-text="$store.offline.pages">0</div><div class="text-xs text-muted">{{ __('pages') }}</div></div>
                    <div class="rounded-xl p-3" style="background:var(--c-hover)"><div class="text-xl font-bold" x-text="$store.offline.media">0</div><div class="text-xs text-muted">{{ __('images / vidéos') }}</div></div>
                    <div class="rounded-xl p-3" style="background:var(--c-hover)"><div class="text-xl font-bold"><span x-text="$store.offline.sizeMb">0</span> {{ __('Mo') }}</div><div class="text-xs text-muted">{{ __('sur l\'appareil') }}</div></div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" class="btn-ghost" data-offline-clear @click="$store.offline.clear();toast('Contenu hors ligne effacé.','success')">{{ __('Effacer le contenu hors ligne') }}</button>
                    <button type="button" class="btn-ghost" @click="$store.offline.refresh()">{{ __('Actualiser') }}</button>
                </div>
            </div>

            <ul class="text-xs text-muted space-y-1 list-disc ml-5">
                <li><strong>{{ __('Lives en direct') }}</strong> {{ __(': un direct se regarde en temps réel, il nécessite donc une connexion. Hors ligne, vous voyez la liste des lives et leurs vignettes telles qu\'elles étaient.') }}</li>
                <li>{{ __('Messages, photos et vocaux écrits sans réseau, ainsi que les j\'aime, commentaires et publications, partent tout seuls dès que la connexion revient. Les paiements demandent une connexion.') }}</li>
                <li>{{ __('Les pages de paiement (Attasa Pay), de réglages et d\'administration ne sont jamais conservées.') }}</li>
                <li>{{ __('Tout est effacé automatiquement quand vous vous déconnectez.') }}</li>
            </ul>
        </div>
    </template>
</div>
