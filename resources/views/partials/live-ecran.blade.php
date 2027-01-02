{{-- Écran partagé (voir resources/js/live-ecran.js) : même place que le lien diffusé, la caméra et la discussion dessous. --}}
<div class="lv-lien lv-ecran" x-show="ecranVisible()" x-cloak data-no-tap data-no-swipe data-ecran @click.stop>
    <div class="lv-lien-ecran" x-ref="ecran" @click="ecranAgrandir()"></div>
    @if($isHost)<p class="lv-ecran-app" x-show="ecranNatif">{{ __('L\'écran de votre téléphone est diffusé. Ouvrez ce que vous voulez montrer ; revenez ici pour lire les messages.') }}</p>@endif
    <div class="lv-lien-barre">
        @if($isHost)
        <span class="lv-lien-titre">{{ __('Vous partagez votre écran') }}</span>
        <button type="button" class="lv-chip" x-show="ecranNatif" @click.stop="ecranArreterApp()" data-ecran-arreter-app><svg class="lv-i lv-i-sm"><use href="#i-x"/></svg> {{ __('Arrêter') }}</button>
        <button type="button" class="lv-chip" x-show="!ecranNatif" :class="{ on: ecranMuet || !ecranAvecSon }" @click.stop="ecranSonBascule()" data-ecran-son><svg class="lv-i lv-i-sm"><use :href="ecranMuet || !ecranAvecSon ? '#i-volume-x' : '#i-volume'"/></svg> <span x-text="ecranMuet || !ecranAvecSon ? trad('Sans son') : trad('Avec son')"></span></button>
        <button type="button" class="lv-chip" x-show="!ecranNatif" @click.stop="ecranArreter()" data-ecran-arreter><svg class="lv-i lv-i-sm"><use href="#i-x"/></svg> {{ __('Arrêter') }}</button>
        @else
        <span class="lv-lien-titre">{{ __(':name partage son écran', ['name' => $live->user->first_name]) }}</span>
        <button type="button" class="lv-chip" @click.stop="ecranAgrandir()" data-ecran-grand>{{ __('Agrandir') }}</button>
        @endif
    </div>
</div>
