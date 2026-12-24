@extends(auth()->check() ? 'layouts.app' : 'layouts.public')
@section('title', 'Installer l\'application – '.$nom)
@section('description', 'Installez '.$nom.' sur votre téléphone ou votre ordinateur : toutes les fonctions du site, en application.')
@section('content')
@php
    $cfg = config('installers');
    $btn = 'btn-primary';
    $aucun = collect($liens)->filter()->isEmpty();
@endphp
<div class="max-w-5xl mx-auto px-4 py-6 space-y-8" data-installer
     x-data="{ os: (() => { const u = navigator.userAgent, p = navigator.platform || ''; if (/android/i.test(u)) return 'android'; if (/iPad|iPhone|iPod/.test(u) || (p === 'MacIntel' && navigator.maxTouchPoints > 1)) return 'ios'; if (/Win/i.test(p) || /Windows/i.test(u)) return 'windows'; if (/Mac/i.test(p)) return 'macos'; if (/Linux|X11|CrOS/i.test(p + u)) return 'linux'; return 'other'; })() }">

    {{-- En-tête --}}
    <section class="card overflow-hidden">
        <div class="p-6 sm:p-10 grid md:grid-cols-[1fr_auto] gap-8 items-center" style="background:linear-gradient(135deg,rgba(251,146,60,.14),rgba(234,88,12,.06))">
            <div>
                <img src="/icons/icon-192.png" alt="" class="w-16 h-16 rounded-2xl shadow-lg mb-4">
                <h1 class="text-3xl sm:text-4xl font-extrabold leading-tight">{{ __('Installez') }} {{ $nom }}</h1>
                <p class="text-muted mt-3 text-lg">{{ __('Une vraie application, sans barre d\'adresse : lives en direct, appels vidéo, messages, Attasa Pay, notifications —') }} <strong>{{ __('toutes les fonctions du site') }}</strong>{{ __(', avec le même compte.') }}</p>

                {{-- Action principale, selon l'appareil --}}
                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <template x-if="$store.pwa.standalone || $store.pwa.installed">
                        <p class="text-green-600 font-semibold" data-installed>{{ __('✓ L\'application est installée sur cet appareil.') }}</p>
                    </template>
                    <template x-if="!$store.pwa.standalone && !$store.pwa.installed && $store.pwa.canPrompt">
                        <button type="button" class="{{ $btn }} btn-lg" data-install-now @click="$store.pwa.install()">{{ __('⬇️ Installer maintenant') }}</button>
                    </template>
                    <template x-if="!$store.pwa.standalone && !$store.pwa.installed && !$store.pwa.canPrompt && os === 'ios'">
                        <p class="font-semibold">{{ __('Sur iPhone/iPad : voir « Ajouter à l\'écran d\'accueil » ci-dessous ↓') }}</p>
                    </template>
                </div>
            </div>
            <div class="hidden md:block text-center" data-qr>
                <div class="bg-white p-3 rounded-2xl inline-block shadow">{!! $qr !!}</div>
                <p class="text-xs text-muted mt-2 max-w-[11rem] mx-auto">{{ __('Scannez avec votre téléphone pour installer l\'application mobile.') }}</p>
            </div>
        </div>
    </section>

    {{-- Plateformes --}}
    <section class="grid gap-4 md:grid-cols-2">
        {{-- Android --}}
        <article class="card card-body" data-platform="android" :class="os === 'android' && 'ring-2 ring-orange-400 order-first'">
            <div class="flex items-center gap-3 mb-2"><span class="text-primary"><x-icon name="smartphone" class="w-8 h-8" /></span><h2 class="font-bold text-lg">{{ __('Android') }}</h2><span x-show="os === 'android'" class="badge ml-auto">{{ __('Votre appareil') }}</span></div>
            <p class="text-sm text-muted mb-4">{{ __('Application plein écran, avec caméra, micro, lives et notifications.') }}</p>
            <div class="flex flex-wrap gap-2">
                @if($liens['play'])<a class="{{ $btn }}" href="{{ $liens['play'] }}" rel="noopener">{{ __('Google Play') }}</a>@endif
                @if($liens['android'])<a class="{{ $liens['play'] ? 'btn-ghost' : $btn }}" href="{{ $liens['android'] }}" download>{{ __('Télécharger l\'APK') }}@if(! empty($poidsApk)) <span class="opacity-80">({{ $poidsApk }})</span>@endif</a>@endif
                <button type="button" class="btn-ghost" x-show="$store.pwa.canPrompt && os === 'android'" @click="$store.pwa.install()">{{ __('Installer depuis le navigateur') }}</button>
                @if(! $liens['play'] && ! $liens['android'])<span class="text-sm text-muted">{{ __('Application Android : bientôt disponible. En attendant, installez depuis Chrome : menu ⋮ → « Installer l\'application ».') }}</span>@endif
            </div>
            @if($liens['android'])<p class="text-xs text-muted mt-2">{{ __('Déjà installée ? Ouvrez le fichier : Android vous proposera la mise à jour et vos données resteront en place.') }}</p>
            <details class="mt-3 text-xs text-muted"><summary class="cursor-pointer font-semibold">{{ __('Comment installer l\'APK ?') }}</summary>
                <ol class="list-decimal ml-5 mt-2 space-y-1"><li>{{ __('Ouvrez le fichier téléchargé.') }}</li><li>{{ __('Si Android le demande, autorisez l\'installation depuis votre navigateur (« Sources inconnues » : réglage propre à Android pour tout fichier hors Google Play).') }}</li><li>{{ __('Touchez « Installer », puis ouvrez') }} {{ $nom }}.</li></ol></details>@endif
        </article>

        {{-- iPhone / iPad --}}
        <article class="card card-body" data-platform="ios" :class="os === 'ios' && 'ring-2 ring-orange-400 order-first'">
            <div class="flex items-center gap-3 mb-2"><span class="text-primary"><x-icon name="smartphone" class="w-8 h-8" /></span><h2 class="font-bold text-lg">iPhone &amp; iPad</h2><span x-show="os === 'ios'" class="badge ml-auto">{{ __('Votre appareil') }}</span></div>
            <p class="text-sm text-muted mb-3">{{ __('Depuis') }} <strong>{{ __('Safari') }}</strong>{{ __(', en 3 gestes (sans App Store) :') }}</p>
            <ol class="list-decimal ml-5 text-sm space-y-1.5">
                <li>{{ __('Touchez le bouton') }} <strong>{{ __('Partager') }}</strong> {{ __('⬆️ en bas de l\'écran.') }}</li>
                <li>{{ __('Choisissez') }} <strong>{{ __('« Sur l\'écran d\'accueil »') }}</strong>.</li>
                <li>{{ __('Touchez') }} <strong>{{ __('Ajouter') }}</strong> {{ __(': l\'icône apparaît comme une application.') }}</li>
            </ol>
            <p class="text-xs text-muted mt-3">{{ __('Notifications : disponibles sur iOS 16.4 et plus, une fois l\'application ajoutée à l\'écran d\'accueil.') }}</p>
        </article>

        {{-- Windows --}}
        <article class="card card-body" data-platform="windows" :class="os === 'windows' && 'ring-2 ring-orange-400 order-first'">
            <div class="flex items-center gap-3 mb-2"><span class="text-primary"><x-icon name="monitor" class="w-8 h-8" /></span><h2 class="font-bold text-lg">{{ __('Windows') }}</h2><span x-show="os === 'windows'" class="badge ml-auto">{{ __('Votre appareil') }}</span></div>
            <p class="text-sm text-muted mb-4">{{ __('Installateur classique (Windows 10 et 11) : raccourci, démarrage rapide, mises à jour automatiques.') }}</p>
            @if($liens['windows'])<a class="{{ $btn }}" href="{{ $liens['windows'] }}" download>{{ __('Télécharger pour Windows') }}</a>
                @unless($cfg['signed']['windows'])<p class="text-xs text-muted mt-3">{{ __('Windows peut afficher « Windows a protégé votre ordinateur » : cliquez sur') }} <strong>{{ __('Informations complémentaires') }}</strong> {{ __('puis') }} <strong>{{ __('Exécuter quand même') }}</strong>{{ __('. Cet avertissement disparaîtra avec la signature officielle de l\'éditeur.') }}</p>@endunless
            @else<span class="text-sm text-muted">{{ __('Bientôt disponible. En attendant : Edge ou Chrome → icône « Installer » dans la barre d\'adresse.') }}</span>@endif
        </article>

        {{-- macOS --}}
        <article class="card card-body" data-platform="macos" :class="os === 'macos' && 'ring-2 ring-orange-400 order-first'">
            <div class="flex items-center gap-3 mb-2"><span class="text-3xl"><x-icon name="monitor" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><h2 class="font-bold text-lg">{{ __('Mac') }}</h2><span x-show="os === 'macos'" class="badge ml-auto">{{ __('Votre appareil') }}</span></div>
            <p class="text-sm text-muted mb-4">{{ __('Image disque à glisser dans Applications (processeurs Apple et Intel).') }}</p>
            @if($liens['macos'])<a class="{{ $btn }}" href="{{ $liens['macos'] }}" download>{{ __('Télécharger pour Mac') }}</a>
                @unless($cfg['signed']['macos'])<p class="text-xs text-muted mt-3">{{ __('Au premier lancement, faites un clic droit sur l\'application →') }} <strong>{{ __('Ouvrir') }}</strong> {{ __('pour confirmer. Cet avertissement disparaîtra avec la signature Apple de l\'éditeur.') }}</p>@endunless
            @else<span class="text-sm text-muted">{{ __('Bientôt disponible. En attendant : Safari → Fichier → « Ajouter au Dock », ou Chrome/Edge → « Installer ».') }}</span>@endif
        </article>

        {{-- Linux --}}
        <article class="card card-body" data-platform="linux" :class="os === 'linux' && 'ring-2 ring-orange-400 order-first'">
            <div class="flex items-center gap-3 mb-2"><span class="text-primary"><x-icon name="monitor" class="w-8 h-8" /></span><h2 class="font-bold text-lg">{{ __('Linux') }}</h2><span x-show="os === 'linux'" class="badge ml-auto">{{ __('Votre appareil') }}</span></div>
            <p class="text-sm text-muted mb-4">{{ __('AppImage (aucune installation : rendez le fichier exécutable puis lancez-le) ou paquet .deb (Debian, Ubuntu).') }}</p>
            <div class="flex flex-wrap gap-2">
                @if($liens['linux'])<a class="{{ $btn }}" href="{{ $liens['linux'] }}" download>{{ __('AppImage') }}</a>@endif
                @if($liens['linux_deb'])<a class="btn-ghost" href="{{ $liens['linux_deb'] }}" download>{{ __('Paquet .deb') }}</a>@endif
                @if(! $liens['linux'] && ! $liens['linux_deb'])<span class="text-sm text-muted">{{ __('Bientôt disponible. En attendant : Chrome/Chromium → « Installer ».') }}</span>@endif
            </div>
        </article>

        {{-- Navigateur --}}
        <article class="card card-body" data-platform="web">
            <div class="flex items-center gap-3 mb-2"><span class="text-3xl"><x-icon name="globe" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><h2 class="font-bold text-lg">{{ __('Depuis le navigateur') }}</h2></div>
            <p class="text-sm text-muted mb-3">{{ __('Sur Chrome, Edge, Brave ou Opera (ordinateur et Android), sans rien télécharger :') }}</p>
            <button type="button" class="{{ $btn }}" x-show="$store.pwa.canPrompt && !$store.pwa.standalone" @click="$store.pwa.install()">{{ __('Installer') }}</button>
            <p class="text-sm" x-show="!$store.pwa.canPrompt && !$store.pwa.standalone">{{ __('Cliquez sur l\'icône') }} <strong>{{ __('Installer') }}</strong> {{ __('⊕ à droite de la barre d\'adresse (ou menu ⋮ → « Installer') }} {{ $nom }} »).</p>
            <p class="text-sm text-green-600 font-semibold" x-show="$store.pwa.standalone">{{ __('✓ Déjà installée.') }}</p>
        </article>
    </section>

    {{-- Confiance --}}
    <section class="card card-body">
        <h2 class="font-bold text-lg mb-3"><x-icon name="lock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Pourquoi installer, et que fait l\'application ?') }}</h2>
        <div class="grid sm:grid-cols-2 gap-x-8 gap-y-2 text-sm">
            <p><strong>{{ __('Même compte, mêmes données.') }}</strong> L'application affiche votre site sécurisé ({{ parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost() }}) : rien n'est dupliqué sur l'appareil.</p>
            <p><strong>{{ __('Permissions à la demande.') }}</strong> {{ __('Caméra et micro uniquement pour les lives et appels ; notifications seulement si vous les activez.') }}</p>
            <p><strong>{{ __('Consultable sans réseau.') }}</strong> {{ __('Même sans compte, tout ce que vous avez vu ou lancé (publications, images, vidéos) reste consultable hors ligne pendant 7 jours (les lives en direct demandent Internet).') }}</p>
            <p><strong>{{ __('Toujours à jour.') }}</strong> {{ __('Les nouveautés du site arrivent sans mise à jour manuelle.') }}</p>
            <p><strong>{{ __('Rien de plus que le site.') }}</strong> {{ __('L\'application n\'accède ni à vos contacts ni à vos fichiers, et n\'ajoute aucun traqueur : vos choix de cookies et de confidentialité s\'appliquent.') }}</p>
        </div>
    </section>
</div>
@endsection
