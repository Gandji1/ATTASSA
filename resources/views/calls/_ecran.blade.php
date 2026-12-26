{{-- Écran d'appel, partagé par la page /calls/{id} et par la fenêtre affichée par-dessus la page quand on décroche.
     $duo : appel à deux. Le reste (nom, photo, état) vient du composant callRoom. --}}
<div class="ap" data-appel :class="{ 'ap-nu': ! barre && status === 'active' }" :data-voie="voie" :data-statut="status" :data-sortie="sortie" @pointerdown="noir || garderEcran()">

    @if($duo)
    <div class="ap-scene" x-show="status !== 'ended' && status !== 'error'">
        {{-- Appel audio : la photo de la personne au centre --}}
        <div class="ap-portrait" x-show="! modeVideo"><img :src="photo" alt=""></div>

        <div class="ap-vue" data-vue="distant" :class="vueDistante" @pointerdown="saisir($event)" @pointerup="lacher($event)">
            <video x-ref="distantVideo" autoplay playsinline muted></video>
            <div class="ap-sans-image" x-show="! imageDistante"><img :src="photo" alt=""></div>
        </div>
        <div class="ap-vue" data-vue="moi" :class="vueLocale" @pointerdown="saisir($event)" @pointerup="lacher($event)">
            <video x-ref="localVideo" autoplay playsinline muted :class="{ 'ap-miroir': avant && ! sharing }"></video>
            <div class="ap-sans-image" x-show="! imageLocale"><x-icon name="video-off" class="w-10 h-10" /></div>
        </div>
    </div>
    <audio x-ref="distantAudio" autoplay></audio>
    @else
    {{-- Groupe et salon : une case par personne (remplies par LiveKit) --}}
    <div x-ref="stage" class="lk-stage ap-groupe" x-show="status !== 'ended' && status !== 'error'" @click="vedette($event)"></div>
    <div x-ref="audio" style="display:none"></div>
    @endif

    <div class="ap-entete">
        <p class="text-lg font-semibold truncate" x-text="titre"></p>
        <p class="text-sm opacity-85" x-text="statusLabel" data-appel-etat></p>
        <p class="text-xs opacity-85" x-show="peerMuet && status === 'active'" x-cloak>{{ __('Micro coupé') }}</p>
    </div>

    <button type="button" x-show="sonBloque" x-cloak @click="enableAudio()" class="ap-son btn btn-primary">
        <span class="inline-flex items-center gap-2"><x-icon name="volume" class="w-5 h-5" /> {{ __('Activer le son') }}</span>
    </button>

    {{-- Choix de la sortie du son quand un casque est aussi branché --}}
    <div class="ap-sorties" x-show="menuSortie" x-cloak @click.outside="menuSortie = false">
        <button type="button" x-show="sorties.includes('ecouteur')" @click="choisirSortie('ecouteur')" :class="{ 'actif': sortie === 'ecouteur' }"><x-icon name="phone" class="w-5 h-5" /> {{ __('Écouteur') }}</button>
        <button type="button" x-show="sorties.includes('hp')" @click="choisirSortie('hp')" :class="{ 'actif': sortie === 'hp' }"><x-icon name="volume" class="w-5 h-5" /> {{ __('Haut-parleur') }}</button>
        <button type="button" x-show="sorties.includes('bluetooth')" @click="choisirSortie('bluetooth')" :class="{ 'actif': sortie === 'bluetooth' }"><x-icon name="headphones" class="w-5 h-5" /> {{ __('Bluetooth') }}</button>
        <button type="button" x-show="sorties.includes('filaire')" @click="choisirSortie('filaire')" :class="{ 'actif': sortie === 'filaire' }"><x-icon name="headphones" class="w-5 h-5" /> {{ __('Écouteurs') }}</button>
    </div>

    <div class="ap-barre" x-show="status !== 'ended' && status !== 'error'">
        <button type="button" x-show="sorties.includes('hp') && sorties.length > 1" x-cloak @click.stop="boutonSortie()" class="ap-bouton" :class="{ 'actif': sortie === 'hp' }" title="{{ __('Haut-parleur') }}" aria-label="{{ __('Haut-parleur') }}" :aria-pressed="sortie === 'hp'" data-haut-parleur>
            <span x-show="sortie !== 'bluetooth' && sortie !== 'filaire'"><x-icon name="volume" class="w-6 h-6" /></span><span x-show="sortie === 'bluetooth' || sortie === 'filaire'" x-cloak><x-icon name="headphones" class="w-6 h-6" /></span>
        </button>
        <button type="button" x-show="! videoOff && ! sharing" x-cloak @click="retourner()" class="ap-bouton" title="{{ __('Retourner la caméra') }}" aria-label="{{ __('Retourner la caméra') }}"><x-icon name="flip" class="w-6 h-6" /></button>
        <button type="button" @click="toggleVideo()" class="ap-bouton" :class="{ 'actif': videoOff }" title="{{ __('Caméra') }}" aria-label="{{ __('Caméra') }}" :aria-pressed="! videoOff">
            <span x-show="! videoOff"><x-icon name="video" class="w-6 h-6" /></span><span x-show="videoOff" x-cloak><x-icon name="video-off" class="w-6 h-6" /></span>
        </button>
        <button type="button" @click="toggleMute()" class="ap-bouton" :class="{ 'actif': muted }" :title="muted ? @js(__('Réactiver le micro')) : @js(__('Couper le micro'))" :aria-label="muted ? @js(__('Réactiver le micro')) : @js(__('Couper le micro'))" :aria-pressed="muted">
            <span x-show="! muted"><x-icon name="mic" class="w-6 h-6" /></span><span x-show="muted" x-cloak><x-icon name="mic-off" class="w-6 h-6" /></span>
        </button>
        <button type="button" @click="shareScreen()" class="ap-bouton ap-ordinateur" :class="{ 'actif': sharing }" title="{{ __('Partager l\'écran') }}" aria-label="{{ __('Partager l\'écran') }}"><x-icon name="monitor" class="w-6 h-6" /></button>
        <button type="button" @click="hangup()" class="ap-bouton ap-raccrocher" title="{{ __('Raccrocher') }}" aria-label="{{ __('Raccrocher') }}"><x-icon name="phone-hangup" class="w-7 h-7" /></button>
    </div>

    <div class="ap-noir" x-show="noir" x-cloak @pointerdown.stop.prevent="toucherNoir()">
        <p class="text-lg font-semibold" x-text="durationFormatted"></p>
        <p class="text-sm">{{ __("Touchez deux fois pour rallumer l'écran") }}</p>
    </div>

    <div class="ap-fin" x-show="status === 'ended' || status === 'error'" x-cloak>
        <img :src="photo" alt="">
        <p class="text-lg font-semibold" x-text="titre"></p>
        <p x-show="status === 'ended'">
            <span x-text="endReason === 'declined' ? trad('Appel refusé') : (endReason === 'missed' ? trad('Pas de réponse') : trad('Appel terminé'))"></span>
            <span x-show="duration > 0" x-text="' • ' + durationFormatted"></span>
        </p>
        <p x-show="error" x-text="error" style="color:#fca5a5"></p>
        <div class="flex gap-3 justify-center mt-3">
            @if($retour === null)
            <button type="button" class="btn btn-primary" @click="fermer()">{{ __('Retour') }}</button>
            @else
                @if($rappel)
                <button type="button" class="btn btn-secondary" x-show="endReason === 'missed' || endReason === 'declined'" @click="rappeler()">{{ __('Rappeler') }}</button>
                @endif
                <a href="{{ $retour }}" class="btn btn-primary">{{ __('Retour') }}</a>
            @endif
        </div>
    </div>
</div>
