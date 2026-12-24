@extends('layouts.app')
@section('title','Paramètres')
@section('content')
@php $u = auth()->user(); $tabs = ['account'=>__('Compte'),'privacy'=>__('Confidentialité'),'notifications'=>__('Notifications'),'offline'=>__('Mode hors ligne'),'security'=>__('Sécurité & 2FA'),'blocking'=>__('Blocages & masquages'),'theme'=>__('Apparence'),'language'=>__('Langue'),'sessions'=>__('Sessions actives'),'data'=>__('Mes données'),'delete'=>__('Supprimer le compte')]; @endphp
<div class="max-w-5xl mx-auto px-4 py-6" x-data="{tab: (location.hash||'#account').slice(1)}" x-init="if(!@js(array_keys($tabs)).includes(tab)) tab='account'" @hashchange.window="tab=location.hash.slice(1)||'account'">
    <h1 class="text-2xl font-bold mb-6">{{ __('Paramètres') }}</h1>
    <div class="flex flex-col md:flex-row gap-6">
        {{-- Menu latéral --}}
        <div class="md:w-56 flex-shrink-0">
            <nav class="card space-y-1 p-2 flex md:block overflow-x-auto">
                @foreach($tabs as $key=>$label)
                <button @click="tab='{{ $key }}';history.replaceState(null,'','#{{ $key }}')" :class="tab==='{{ $key }}'?'sidebar-link active':'sidebar-link'" class="w-full text-left whitespace-nowrap">{{ $label }}</button>
                @endforeach
            </nav>
        </div>

        <div class="flex-1 min-w-0">
            {{-- Compte --}}
            <div x-show="tab==='account'" class="space-y-4">
                <div class="card card-body space-y-4">
                    <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">{{ __('Informations du compte') }}</h2>
                    <form class="space-y-3" onsubmit="event.preventDefault();const f=Object.fromEntries(new FormData(this));act('/profile','PUT',f).then(()=>toast('Profil mis à jour','success'))">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Prénom') }}</label><input type="text" name="first_name" value="{{ $u->first_name }}" class="input-field" required maxlength="50"></div>
                            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Nom') }}</label><input type="text" name="last_name" value="{{ $u->last_name }}" class="input-field" required maxlength="50"></div>
                        </div>
                        <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Nom d\'utilisateur') }}</label><input type="text" name="username" value="{{ $u->username }}" class="input-field" placeholder="{{ __('pseudo') }}" pattern="[A-Za-z0-9._]+" maxlength="50"><p class="text-xs text-muted mt-1">{{ __('Lettres, chiffres, points et tirets bas. Votre profil :') }} {{ url('/') }}{{ __('/pseudo') }}</p></div>
                        <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Bio') }}</label><textarea name="bio" class="textarea-field" rows="3" maxlength="101">{{ $u->bio }}</textarea></div>
                        <button type="submit" class="btn-primary">{{ __('Enregistrer') }}</button>
                        <a href="{{ route('profile.edit') }}" class="btn-ghost ml-2">{{ __('Plus d\'informations (ville, travail, études…)') }}</a>
                    </form>
                </div>
                <div class="card card-body space-y-3">
                    <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">{{ __('Adresse e-mail') }}</h2>
                    <p class="text-sm text-muted">{{ __('Adresse actuelle :') }} <b>{{ $u->email }}</b> — {!! $u->email_verified_at ? '<span class="text-green-600">vérifiée</span>' : '<span class="text-orange-600">non vérifiée</span>' !!}</p>
                    <form class="space-y-3" onsubmit="event.preventDefault();act('/settings/email','PUT',Object.fromEntries(new FormData(this))).then(d=>{toast(d.message||'Adresse inchangée','success');this.reset()})">
                        <input type="email" name="email" placeholder="{{ __('Nouvelle adresse e-mail') }}" class="input-field" required>
                        <input type="password" name="password" placeholder="{{ __('Mot de passe actuel') }}" class="input-field" required autocomplete="current-password">
                        <button type="submit" class="btn-primary">{{ __('Changer l\'adresse') }}</button>
                    </form>
                </div>
            </div>

            {{-- Confidentialité --}}
            <div x-show="tab==='privacy'" x-cloak class="card card-body space-y-4">
                <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">{{ __('Confidentialité') }}</h2>
                <a href="{{ route('verification.create') }}" class="block p-3 rounded-xl bg-surface text-sm"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $u->is_verified ? 'Votre compte est vérifié' : 'Demander le badge de vérification' }} →</a>
                <div class="p-3 rounded-xl bg-surface text-sm flex items-center justify-between gap-3 flex-wrap" data-cookie-setting>
                    <span><x-icon name="cookie" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Publicité personnalisée :') }} <strong>{{ $u->ad_personalization === true ? 'acceptée' : ($u->ad_personalization === false ? 'refusée' : 'non choisie (publicités non ciblées)') }}</strong></span>
                    <button type="button" class="btn-ghost text-xs" onclick="window.dispatchEvent(new Event('cookie-settings'))">{{ __('Modifier mon choix') }}</button>
                </div>
                <form class="space-y-4" onsubmit="event.preventDefault();const f=Object.fromEntries(new FormData(this));['show_online_status','show_read_receipts','reel_allow_duet','reel_allow_stitch','reel_allow_sound','reel_allow_video_reply'].forEach(k=>f[k]=f[k]==='1');act('/settings/privacy','PUT',f).then(()=>toast('Confidentialité enregistrée','success'))">
                    @foreach([
                        'privacy_profile'       => ['Qui peut voir mon profil ?', ['public'=>'Tout le monde','friends'=>'Mes amis','only_me'=>'Moi uniquement']],
                        'privacy_friends'       => ['Qui peut voir ma liste d\'amis ?', ['public'=>'Tout le monde','friends'=>'Mes amis','only_me'=>'Moi uniquement']],
                        'privacy_posts_default' => ['Visibilité par défaut de mes publications', ['public'=>'Public','friends'=>'Amis','only_me'=>'Moi uniquement']],
                        'who_can_add_friends'   => ['Qui peut m\'envoyer une demande d\'ami ?', ['everyone'=>'Tout le monde','friends_of_friends'=>'Amis d\'amis uniquement']],
                        'privacy_search_email'  => ['Qui peut me trouver avec mon e-mail ?', ['everyone'=>'Tout le monde','friends'=>'Mes amis','only_me'=>'Personne']],
                        'privacy_search_phone'  => ['Qui peut me trouver avec mon téléphone ?', ['everyone'=>'Tout le monde','friends'=>'Mes amis','only_me'=>'Personne']],
                    ] as $field => [$label, $options])
                    <div><label class="text-sm font-medium block mb-1">{{ $label }}</label>
                    <select name="{{ $field }}" class="input-field">@foreach($options as $val=>$text)<option value="{{ $val }}" @selected($u->$field === $val)>{{ $text }}</option>@endforeach</select></div>
                    @endforeach
                    @foreach(['show_online_status'=>'Afficher mon statut « en ligne »','show_read_receipts'=>'Accusés de lecture (messages « vu »)','reel_allow_duet'=>'Reels : autoriser les duos (par défaut)','reel_allow_stitch'=>'Reels : autoriser les collages (par défaut)','reel_allow_sound'=>'Reels : autoriser l\'usage du son de mes reels (par défaut)','reel_allow_video_reply'=>'Autoriser les réponses par vidéo à mes commentaires'] as $field=>$label)
                    <div><label class="text-sm font-medium block mb-1">{{ $label }}</label>
                    <select name="{{ $field }}" class="input-field"><option value="1" @selected($u->$field)>{{ __('Activé') }}</option><option value="0" @selected(! $u->$field)>{{ __('Désactivé') }}</option></select></div>
                    @endforeach
                    <p class="text-xs text-muted">{{ __('Si vous désactivez les accusés de lecture, vous ne verrez pas non plus ceux des autres.') }}</p>
                    <button type="submit" class="btn-primary">{{ __('Enregistrer') }}</button>
                </form>
            </div>

            {{-- Notifications --}}
            <div x-show="tab==='notifications'" x-cloak>
                @include('settings._notifications')
            </div>

            {{-- Mode hors ligne --}}
            <div x-show="tab==='offline'" x-cloak class="space-y-4">
                @include('settings._offline')

                {{-- Économie de données : Internet coûte cher, ce réglage le fait sentir tout de suite --}}
                <div class="card card-body space-y-3">
                    <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">{{ __('Économiser mes données') }}</h2>
                    <p class="text-sm text-muted">
                        {{ __('Quand ce mode est activé : aucune vidéo ne démarre toute seule dans le fil (vous touchez
                        celle que vous voulez voir), rien n\'est préchargé à l\'avance, et les images arrivent en
                        version légère. Vos vidéos déjà vues restent lisibles hors connexion.') }}
                    </p>
                    <form method="POST" action="{{ route('economie-donnees') }}">
                        @csrf
                        <input type="hidden" name="actif" value="{{ $u->data_saver ? 0 : 1 }}">
                        @if($u->data_saver)
                        <p class="text-sm mb-2"><b>{{ __('Activé.') }}</b> {{ __('Vous dépensez le minimum de forfait.') }}</p>
                        <button type="submit" class="btn btn-ghost">{{ __('Désactiver l\'économie de données') }}</button>
                        @else
                        <button type="submit" class="btn btn-primary">{{ __('Activer l\'économie de données') }}</button>
                        @endif
                    </form>
                </div>
            </div>

            {{-- Sécurité --}}
            <div x-show="tab==='security'" x-cloak class="card card-body space-y-6" x-data="{qr:null, secret:null, codes:null}">
                <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">Sécurité & 2FA</h2>
                <div>
                    <h3 class="font-semibold mb-3">{{ $hasPassword ? 'Changer le mot de passe' : 'Définir un mot de passe' }}</h3>
                    @unless($hasPassword)
                    <p class="text-sm text-muted mb-3">{{ __('Votre compte a été créé avec Google ou Apple. Définissez un mot de passe pour pouvoir aussi vous connecter par e-mail et activer la double authentification.') }}</p>
                    @endunless
                    <form class="space-y-3" onsubmit="event.preventDefault();act('/settings/password','PUT',Object.fromEntries(new FormData(this))).then(()=>{toast('Mot de passe enregistré. Vos autres appareils ont été déconnectés.','success');this.reset();@if(! $hasPassword) setTimeout(()=>location.reload(),900) @endif})">
                        @if($hasPassword)<input type="password" name="current_password" placeholder="{{ __('Mot de passe actuel') }}" class="input-field" required autocomplete="current-password">@endif
                        <input type="password" name="password" placeholder="{{ __('Nouveau mot de passe (8 caractères minimum)') }}" class="input-field" required minlength="8" autocomplete="new-password">
                        <input type="password" name="password_confirmation" placeholder="{{ __('Confirmer') }}" class="input-field" required autocomplete="new-password">
                        <button type="submit" class="btn-primary">{{ __('Enregistrer') }}</button>
                    </form>
                </div>
                <div class="border-t pt-4" style="border-color:var(--c-border)">
                    <h3 class="font-semibold mb-2">{{ __('Authentification à deux facteurs') }}</h3>
                    @if(! $u->two_factor_enabled)
                    <p class="text-sm text-muted mb-3">{{ __('Protégez votre compte avec une 2ème couche de sécurité (application d\'authentification).') }}</p>
                    <div x-show="!qr">
                        <form class="flex gap-2" @submit.prevent="act('/settings/2fa/enable','POST',{password:$event.target.password.value}).then(d=>{qr=d.qr_url;secret=d.secret})">
                            <input type="password" name="password" placeholder="{{ __('Votre mot de passe') }}" class="input-field" required>
                            <button class="btn-accent whitespace-nowrap">{{ __('Activer la 2FA') }}</button>
                        </form>
                    </div>
                    <div x-show="qr" x-cloak class="mt-4 p-4 bg-surface rounded-xl text-center">
                        <img :src="qr" class="mx-auto mb-3 w-40 h-40" alt="{{ __('QR code 2FA') }}">
                        <p class="text-xs text-muted mb-2">{{ __('Ou saisissez cette clé :') }} <code x-text="secret"></code></p>
                        <p class="text-sm mb-3">{{ __('Scannez avec votre application d\'authentification, puis entrez le code à 6 chiffres :') }}</p>
                        <input type="text" id="fa-code" inputmode="numeric" maxlength="6" placeholder="000000" class="input-field text-center w-40 mx-auto mb-3">
                        <button class="btn-primary" @click="act('/settings/2fa/confirm','POST',{code:document.getElementById('fa-code').value}).then(d=>{codes=d.recovery_codes;qr=null})">{{ __('Confirmer') }}</button>
                    </div>
                    @else
                    <p class="text-sm text-green-600 mb-3"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('La 2FA est activée. Codes de secours restants :') }} {{ $recoveryCount }}.</p>
                    <div class="flex flex-wrap gap-2">
                        <button class="btn-ghost" onclick="const p=prompt('Mot de passe pour générer de nouveaux codes de secours :');if(p)act('/settings/2fa/recovery-codes','POST',{password:p}).then(d=>{const el=document.getElementById('recovery-box');el.textContent=d.recovery_codes.join('  ');el.parentElement.classList.remove('hidden')})">{{ __('Nouveaux codes de secours') }}</button>
                        <button class="btn-ghost text-red-500" onclick="const p=prompt('Entrez votre mot de passe pour désactiver la 2FA :');if(p)act('/settings/2fa','DELETE',{password:p}).then(()=>location.reload())">{{ __('Désactiver la 2FA') }}</button>
                    </div>
                    <div class="hidden mt-3 p-3 bg-surface rounded-xl text-sm"><p class="font-semibold mb-1">{{ __('Conservez ces codes en lieu sûr (usage unique) :') }}</p><code id="recovery-box" class="break-all"></code></div>
                    @endif
                    <div x-show="codes" x-cloak class="mt-4 p-4 bg-surface rounded-xl">
                        <p class="font-semibold mb-2"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('2FA activée. Notez ces codes de secours — ils ne seront plus affichés :') }}</p>
                        <code class="break-all text-sm" x-text="(codes||[]).join('   ')"></code>
                        <div class="mt-3"><button class="btn-primary text-sm" onclick="location.reload()">{{ __('J\'ai noté mes codes') }}</button></div>
                    </div>
                </div>
            </div>

            {{-- Appareils de confiance & comptes reliés (fait partie de l'onglet Sécurité) --}}
            <div x-show="tab==='security'" x-cloak class="card card-body space-y-6 mt-4">
                @if($u->two_factor_enabled)
                <div>
                    <h3 class="font-semibold mb-1">{{ __('Appareils de confiance') }}</h3>
                    <p class="text-sm text-muted mb-3">{{ __('Sur ces appareils, le code à deux facteurs n\'est pas redemandé (30 jours). Retirez-en un si vous ne le reconnaissez pas.') }}</p>
                    <div id="trusted-list" class="space-y-2">
                        @forelse($trustedDevices as $d)
                        <div class="flex items-center gap-3 p-3 rounded-xl bg-surface" data-trusted="{{ $d->id }}">
                            <div class="flex-1 min-w-0">
                                <p class="font-semibold text-sm">{{ $d->device_name ?: 'Appareil' }}</p>
                                <p class="text-xs text-muted">{{ $d->ip_address }} · utilisé {{ $d->last_used_at?->diffForHumans() ?? 'jamais' }} · expire {{ $d->expires_at?->diffForHumans() }}</p>
                            </div>
                            <button class="btn-ghost text-xs" onclick="act('/settings/trusted-devices/{{ $d->id }}','DELETE').then(()=>this.closest('[data-trusted]').remove())">{{ __('Retirer') }}</button>
                        </div>
                        @empty
                        <p class="text-sm text-muted" id="trusted-empty">{{ __('Aucun appareil de confiance.') }}</p>
                        @endforelse
                    </div>
                    @if($trustedDevices->count() > 1)
                    <button class="btn-ghost text-red-500 mt-2" onclick="act('/settings/trusted-devices','DELETE').then(()=>location.reload())">{{ __('Retirer tous les appareils') }}</button>
                    @endif
                </div>
                @endif
                @if(count(\App\Support\SocialAuth::available()))
                <div class="@if($u->two_factor_enabled) border-t pt-4 @endif" style="border-color:var(--c-border)">
                    <h3 class="font-semibold mb-1">{{ __('Comptes reliés') }}</h3>
                    <p class="text-sm text-muted mb-3">{{ __('Connectez-vous en un clic avec ces services.') }}</p>
                    @error('social')<p class="text-sm mb-2" style="color:#dc2626">{{ $message }}</p>@enderror
                    <div class="space-y-2">
                    @foreach(\App\Support\SocialAuth::available() as $prov)
                        <div class="flex items-center gap-3 p-3 rounded-xl bg-surface">
                            <p class="flex-1 font-semibold text-sm">{{ \App\Support\SocialAuth::label($prov) }}
                                <span class="text-xs font-normal {{ in_array($prov, $socialLinked) ? 'text-green-600' : 'text-muted' }}">· {{ in_array($prov, $socialLinked) ? 'relié' : 'non relié' }}</span></p>
                            @if(in_array($prov, $socialLinked))
                                <button class="btn-ghost text-xs" onclick="act('/settings/social/{{ $prov }}','DELETE').then(()=>location.reload())">{{ __('Dissocier') }}</button>
                            @else
                                <a class="btn-ghost text-xs" href="{{ route('auth.social', ['provider'=>$prov, 'link'=>1]) }}">{{ __('Relier') }}</a>
                            @endif
                        </div>
                    @endforeach
                    </div>
                </div>
                @endif
            </div>

            {{-- Contenu réservé aux adultes : jamais montré sans ce choix explicite --}}
            <div x-show="tab==='privacy'" x-cloak class="card card-body space-y-3">
                <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">{{ __('Contenu réservé aux adultes') }}</h2>
                <p class="text-sm text-muted">
                    {{ __('Certaines publications sont signalées comme réservées aux adultes. Elles n\'apparaissent jamais
                    publiquement : ni dans le fil, ni dans la découverte, ni dans la recherche, ni dans les hashtags.
                    Vous ne les verrez que si vous le demandez ici.') }}
                </p>
                @if($u->adult_opt_in && $u->adult_confirmed_at)
                <p class="text-sm"><b>{{ __('Activé.') }}</b> {{ __('Ces contenus apparaissent dans votre fil, l\'aperçu masqué jusqu\'à ce que vous touchiez la publication.') }}</p>
                <form method="POST" action="{{ route('contenu-adulte.desactiver') }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-ghost">{{ __('Ne plus me montrer ces contenus') }}</button>
                </form>
                @else
                <p class="text-sm text-muted">{{ __('Réservé aux membres de 18 ans ou plus.') }}</p>
                <form method="POST" action="{{ route('contenu-adulte.activer') }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">{{ __('J\'ai 18 ans ou plus, me montrer ces contenus') }}</button>
                </form>
                @endif
                <p class="text-[11px] text-muted pt-2 border-t" style="border-color:var(--c-border)">
                    {{ __('Un contenu mettant en scène une personne mineure ou n\'ayant pas consenti est interdit et puni par la loi :
                    signalez-le, il sera retiré et le compte sanctionné.') }}
                </p>
            </div>

            {{-- Blocages & masquages --}}
            <div x-show="tab==='blocking'" x-cloak class="card card-body space-y-4">
                <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">Blocages & masquages</h2>
                <p class="text-sm text-muted">{{ __('Vous avez bloqué') }} <b>{{ $blockedCount }}</b> {{ __('compte(s) et masqué') }} <b>{{ $mutedCount }}</b> {{ __('compte(s) de votre fil.') }}</p>
                <a href="{{ route('friends.index') }}#blocked" class="btn-ghost inline-block">{{ __('Gérer les comptes bloqués et masqués →') }}</a>
                <a href="{{ route('friends.lists') }}" class="btn-ghost inline-block">{{ __('Gérer mes listes d\'amis →') }}</a>
            </div>

            {{-- Thème --}}
            <div x-show="tab==='theme'" x-cloak class="card card-body">
                <h2 class="text-lg font-bold border-b pb-3 mb-4" style="border-color:var(--c-border)">{{ __('Apparence') }}</h2>
                <p class="text-sm text-muted mb-4">{{ __('Choisissez la couleur de votre application. Votre choix est enregistré sur votre compte et vous le retrouvez sur tous vos appareils.') }}</p>
                @include('partials.theme-picker')
                <div class="mt-5 pt-4 border-t flex flex-wrap items-center gap-3" style="border-color:var(--c-border)">
                    <button type="button" class="btn btn-ghost" @click="$store.theme.toggleDark()">
                        <span x-text="$store.theme.isDark() ? 'Passer en mode clair' : 'Passer en mode sombre'"></span>
                    </button>
                    <span class="text-xs text-muted">{{ __('Le mode sombre garde la couleur que vous avez choisie.') }}</span>
                </div>
            </div>

            {{-- Langue --}}
            <div x-show="tab==='language'" x-cloak class="card card-body">
                <h2 class="text-lg font-bold border-b pb-3 mb-4" style="border-color:var(--c-border)">{{ __('Langue') }}</h2>
                <form method="POST" action="{{ route('settings.language') }}" class="space-y-3">
                    @csrf @method('PUT')
                    <select name="language" class="input-field">
                        @foreach(['fr'=>'Français','en'=>'English'] as $code=>$label)
                        <option value="{{ $code }}" @selected(($u->language ?? app()->getLocale()) === $code)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                    <button class="btn-primary">{{ __('Enregistrer') }}</button>
                    <p class="text-xs text-muted">{{ __('Attasa est écrit en français. L\'anglais ne traduit pour l\'instant que les écrans de connexion, les messages d\'erreur et le fil.') }}</p>
                </form>
            </div>

            {{-- Sessions --}}
            <div x-show="tab==='sessions'" x-cloak class="card card-body space-y-3">
                <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">{{ __('Sessions actives') }}</h2>
                @forelse($sessions as $s)
                <div class="flex items-center gap-3 p-3 rounded-xl bg-surface">
                    <div class="flex-1 min-w-0">
                        <p class="font-semibold text-sm">{{ $s['device'] }} @if($s['is_current'])<span class="text-xs text-green-600 ml-1">{{ __('· cet appareil') }}</span>@endif</p>
                        <p class="text-xs text-muted">{{ $s['ip_address'] }} {{ __('· active') }} {{ $s['last_activity'] }}</p>
                    </div>
                    @unless($s['is_current'])
                    <button class="btn-ghost text-xs" onclick="act('/settings/sessions/{{ $s['id'] }}','DELETE').then(()=>this.closest('.flex').remove())">{{ __('Déconnecter') }}</button>
                    @endunless
                </div>
                @empty
                <p class="text-sm text-muted">{{ __('Aucune session enregistrée (le suivi des sessions nécessite le pilote de session « database »).') }}</p>
                @endforelse
                @if(count($sessions) > 1)
                <button class="btn-ghost text-red-500" onclick="act('/settings/sessions','DELETE').then(()=>location.reload())">{{ __('Déconnecter tous les autres appareils') }}</button>
                @endif
            </div>

            {{-- Mes données --}}
            <div x-show="tab==='data'" x-cloak class="card card-body space-y-4">
                <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">{{ __('Mes données') }}</h2>
                <div>
                    <h3 class="font-semibold mb-1">{{ __('Télécharger une copie de mes données') }}</h3>
                    <p class="text-sm text-muted mb-2">{{ __('Profil, publications, commentaires, amis, messages envoyés, historique de recherche… au format JSON.') }}</p>
                    <form method="POST" action="{{ route('settings.export') }}">@csrf<button class="btn-primary">{{ __('Télécharger mes données') }}</button></form>
                </div>
                <div class="border-t pt-4" style="border-color:var(--c-border)">
                    <h3 class="font-semibold mb-1">{{ __('Désactiver temporairement mon compte') }}</h3>
                    <p class="text-sm text-muted mb-2">{{ __('Votre profil devient invisible. Il se réactive à votre prochaine connexion.') }}</p>
                    <button class="btn-ghost" onclick="const p=prompt('Mot de passe pour désactiver votre compte :');if(p)act('/settings/deactivate','POST',{password:p}).then(()=>location='/login')">{{ __('Désactiver mon compte') }}</button>
                </div>
            </div>

            {{-- Suppression --}}
            <div x-show="tab==='delete'" x-cloak class="card card-body space-y-3">
                <h2 class="text-lg font-bold border-b pb-3 text-red-600" style="border-color:var(--c-border)">{{ __('Supprimer le compte') }}</h2>
                <p class="text-sm text-muted">Vos publications, commentaires, messages envoyés, amis, photos, vidéos et documents sont effacés, et votre compte est anonymisé. Cette action est irréversible. Sont conservés, sans aucune donnée d'identité : l'historique de votre portefeuille (obligation comptable) et les signalements ou sanctions. Il faut d'abord retirer votre solde et attendre la fin des retraits, campagnes publicitaires ou billets d'événement en cours.</p>
                <form class="space-y-3" onsubmit="event.preventDefault();if(confirm('Supprimer définitivement votre compte ?'))act('/settings/account','DELETE',Object.fromEntries(new FormData(this))).then(()=>location='/login')">
                    <input type="password" name="password" placeholder="{{ __('Votre mot de passe') }}" class="input-field" required>
                    <input type="text" name="confirm" placeholder="{{ __('Tapez SUPPRIMER pour confirmer') }}" class="input-field" required>
                    <button class="btn-primary" style="background:#dc2626">{{ __('Supprimer mon compte') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
