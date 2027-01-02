{{-- Téléphone Android : l'application installée capture l'écran (voir resources/js/live-ecran.js). --}}
<div class="space-y-2" data-ecran-depuis="{{ (int) config('installers.android.ecran_depuis') }}">
    <div class="space-y-2" x-show="ecranAppPerimee">
        <p class="text-sm">{{ __('Mettez à jour l\'application Attasa pour partager l\'écran de votre téléphone.') }}</p>
        <a :href="$store.pwa.links.android || '/installer/telecharger/android'" class="btn btn-primary w-full" @click="$store.pwa.majLancee = true" data-install-download data-no-progress>{{ __('Mettre à jour') }}</a>
    </div>
    <div class="space-y-2" x-show="!ecranAppPerimee">
        <a :href="ecranLienApp || null" class="btn btn-primary w-full" :class="{ 'opacity-50 pointer-events-none': !ecranLienApp }" @click="ecranAndroidLancer()" data-no-progress data-ecran-app>{{ __('Partager l\'écran de mon téléphone') }}</a>
        <p class="text-sm opacity-80">{{ __('L\'application Attasa s\'ouvre : acceptez, choisissez l\'application à montrer, puis lancez votre contenu. Son et micro se coupent dans la notification « Partage en cours ». Les écouteurs évitent l\'écho. Certaines applications protégées (banque, films) restent noires.') }}</p>
        <p class="text-sm opacity-80" x-show="!$store.pwa.inAndroidApp">{{ __('Il faut l\'application Android Attasa (fichier APK) sur ce téléphone.') }} <a href="/installer/telecharger/android" class="underline" data-no-progress data-install-download>{{ __('La télécharger') }}</a></p>
    </div>
    <p class="text-sm" x-show="ecranCodeErreur" x-text="ecranCodeErreur"></p>
</div>
