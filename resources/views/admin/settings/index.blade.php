@extends('layouts.app')
@section('title','Paramètres du site')
@section('content')
@php
    $v = fn ($k, $d = '') => $values[$k] ?? $d;
    $on = fn ($k, $d = '1') => (string) ($values[$k] ?? $d) === '1';
    $modules = [
        'lives_enabled' => ['radio', __('Lives'), __('Diffusions en direct')],
        'stories_enabled' => ['clapper', __('Stories & à la une'), __('Stories de 24 h et stories à la une')],
        'reels_enabled' => ['video', __('Reels'), __('Vidéos courtes verticales')],
        'watch_enabled' => ['play-circle', __('Watch'), __('Vidéos à regarder')],
        'rooms_enabled' => ['mic', __('Rooms audio'), __('Salons vocaux')],
        'games_enabled' => ['gamepad', __('Jeux'), __('Défis entre amis')],
        'marketplace_enabled' => ['cart', __('Marketplace'), __('Petites annonces et paiement sécurisé')],
        'jobs_enabled' => ['briefcase', __('Emplois'), 'Offres d\'emploi'],
        'ads_enabled' => ['megaphone', __('Publicités'), __('Régie et boost de publications')],
        'wallet_enabled' => ['wallet', __('Portefeuille'), __('Recharges, envois, étoiles, retraits')],
        'creator_program_enabled' => ['sparkles', __('Programme créateur'), __('Rémunération des vues')],
    ];
    $nav = ['general' => ['settings', __('Général')], 'modules' => ['sliders', __('Modules')], 'media' => ['image', __('Médias')], 'moderation' => ['shield', __('Modération')], 'automatique' => ['sparkles', __('Messages automatiques')]];
    foreach (\App\Services\SiteConfig::SECTIONS as $k => $lib) $nav['cfg-'.$k] = ['wallet', $lib];
    $units = fn ($u) => $u ? ' <span class="text-muted">'.e($u).'</span>' : '';
@endphp
<div class="max-w-5xl mx-auto px-4 py-6" x-data="settingsPage()">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold"><x-icon name="settings" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Paramètres du site') }}</h1>
            <p class="text-sm text-muted">{{ __('Chaque réglage ci-dessous s\'applique immédiatement, sans redéploiement. Toute modification est inscrite dans le') }} <a class="underline" href="{{ route('admin.audit.index') }}">{{ __('journal d\'audit') }}</a>.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('admin.finance.index') }}" class="btn-ghost text-sm"><x-icon name="wallet" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> Commissions &amp; tarifs</a>
            <a href="{{ route('admin.payment-providers.index') }}" class="btn-ghost text-sm"><x-icon name="link" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ __('Passerelles de paiement') }}</a>
            <a href="{{ route('admin.announcements.index') }}" class="btn-ghost text-sm"><x-icon name="megaphone" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ __('Annonces') }}</a>
        </div>
    </div>

    @if($on('maintenance_mode', '0'))
    <div class="card card-body mb-5" style="border-left:4px solid #dc2626"><strong><x-icon name="alert" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ __('Le site est en maintenance.') }}</strong> {{ __('Les visiteurs et les membres voient le message de maintenance ; l\'équipe (administrateurs, modérateurs) passe toujours.') }}</div>
    @endif

    <div class="grid md:grid-cols-[13rem_1fr] gap-6 items-start">
        <nav class="hidden md:block sticky top-20 card card-body text-sm space-y-1" aria-label="{{ __('Sections') }}">
            @foreach($nav as $id => [$ic, $lib])
                <a href="#{{ $id }}" class="flex items-center gap-2 py-1 hover:underline"><x-icon :name="$ic" class="w-4 h-4" /> {{ $lib }}</a>
            @endforeach
        </nav>

        <form id="settings-form" class="space-y-5" @submit.prevent="save($el)">
            <div class="card card-body" id="general">
                <h2 class="font-bold mb-3">{{ __('Général') }}</h2>
                <div class="space-y-4">
                    <div>
                        <label class="text-sm font-medium" for="set-site_name">{{ __('Nom du site') }}</label>
                        <input id="set-site_name" name="settings[site_name]" value="{{ $v('site_name', config('app.name')) }}" maxlength="60" class="input-field mt-1">
                        <p class="text-xs text-muted mt-1">{{ __('Affiché dans le titre des pages, les e-mails et l\'application.') }}</p>
                    </div>
                    @foreach(['allow_register' => ['Inscriptions ouvertes', 'Désactivez pour fermer la création de comptes (les membres existants se connectent normalement).', '1'], 'require_email_verification' => ['Exiger la confirmation de l\'e-mail', 'Les membres avec un e-mail doivent le confirmer avant d\'utiliser le site.', '0'], 'maintenance_mode' => ['Mode maintenance', 'Ferme le site au public ; l\'équipe garde l\'accès.', '0']] as $k => [$lib, $aide, $def])
                    <div class="flex items-start justify-between gap-4">
                        <div><div class="text-sm font-medium">{{ $lib }}</div><p class="text-xs text-muted">{{ $aide }}</p></div>
                        <label class="toggle w-12 flex-shrink-0"><input type="hidden" name="settings[{{ $k }}]" value="0"><input type="checkbox" name="settings[{{ $k }}]" value="1" @checked($on($k, $def)) aria-label="{{ $lib }}"><div class="toggle-track"></div><div class="toggle-thumb"></div></label>
                    </div>
                    @endforeach
                    <div>
                        <label class="text-sm font-medium" for="set-maintenance_message">{{ __('Message de maintenance') }}</label>
                        <textarea id="set-maintenance_message" name="settings[maintenance_message]" rows="2" maxlength="500" class="input-field mt-1">{{ $v('maintenance_message') }}</textarea>
                    </div>
                </div>
            </div>

            <div class="card card-body" id="modules">
                <h2 class="font-bold mb-1">{{ __('Modules') }}</h2>
                <p class="text-xs text-muted mb-3">{{ __('Un module désactivé disparaît de la navigation et son accès est refusé.') }}</p>
                <div class="grid sm:grid-cols-2 gap-3">
                    @foreach($modules as $k => [$ic, $lib, $aide])
                    <div class="flex items-center justify-between gap-3 p-3 rounded-lg" style="background:var(--c-surface-2,rgba(0,0,0,.04))">
                        <div class="flex items-center gap-3 min-w-0"><x-icon :name="$ic" class="w-5 h-5 flex-shrink-0" /><div class="min-w-0"><div class="text-sm font-medium">{{ $lib }}</div><div class="text-xs text-muted truncate">{{ $aide }}</div></div></div>
                        <label class="toggle w-12 flex-shrink-0"><input type="hidden" name="settings[{{ $k }}]" value="0"><input type="checkbox" name="settings[{{ $k }}]" value="1" @checked($on($k)) aria-label="{{ $lib }}"><div class="toggle-track"></div><div class="toggle-thumb"></div></label>
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="card card-body" id="media">
                <h2 class="font-bold mb-1">{{ __('Médias') }}</h2>
                <p class="text-xs text-muted mb-3">{{ __('Appliqué à chaque publication, côté application et côté serveur.') }}</p>
                <div class="grid sm:grid-cols-3 gap-4">
                    <div><label class="text-sm font-medium" for="set-max_image_size_mb">{{ __('Image : taille max') }}</label><input id="set-max_image_size_mb" type="number" min="1" max="50" name="settings[max_image_size_mb]" value="{{ $v('max_image_size_mb', 10) }}" class="input-field mt-1"><p class="text-xs text-muted mt-1">{{ __('Mo (1 à 50)') }}</p></div>
                    <div><label class="text-sm font-medium" for="set-max_video_size_mb">{{ __('Vidéo, audio, PDF : taille max') }}</label><input id="set-max_video_size_mb" type="number" min="5" max="1000" name="settings[max_video_size_mb]" value="{{ $v('max_video_size_mb', 1000) }}" class="input-field mt-1"><p class="text-xs text-muted mt-1">{{ __('Mo (5 à 1000 ; les vidéos sont recodées en version légère)') }}</p></div>
                    <div><label class="text-sm font-medium" for="set-max_files_per_post">{{ __('Fichiers par publication') }}</label><input id="set-max_files_per_post" type="number" min="1" max="20" name="settings[max_files_per_post]" value="{{ $v('max_files_per_post', 10) }}" class="input-field mt-1"><p class="text-xs text-muted mt-1">1 à 20</p></div>
                </div>
            </div>

            <div class="card card-body" id="moderation">
                <h2 class="font-bold mb-3">{{ __('Modération') }}</h2>
                <div class="space-y-3">
                    <div>
                        <label class="text-sm font-medium" for="set-word_filter_mode">{{ __('Filtre de mots interdits') }}</label>
                        <select id="set-word_filter_mode" name="settings[word_filter_mode]" class="input-field mt-1">
                            <option value="mask" @selected($v('word_filter_mode','mask') === 'mask')>{{ __('Masquer les mots (***) et publier') }}</option>
                            <option value="reject" @selected($v('word_filter_mode') === 'reject')>{{ __('Refuser le texte') }}</option>
                            <option value="off" @selected($v('word_filter_mode') === 'off')>{{ __('Désactivé') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-sm font-medium" for="set-banned_words">{{ __('Mots interdits') }}</label>
                        <textarea id="set-banned_words" name="settings[banned_words]" rows="5" class="input-field mt-1" placeholder="{{ __('Un mot ou une expression par ligne') }}">{{ implode("\n", (array) json_decode((string) $v('banned_words', '[]'), true)) }}</textarea>
                        <p class="text-xs text-muted mt-1">{{ __('Mots entiers, sans tenir compte de la casse (500 maximum).') }}</p>
                    </div>
                </div>
            </div>

            <div class="card card-body" id="automatique">
                <h2 class="font-bold mb-1">{{ __('Messages automatiques') }}</h2>
                <p class="text-xs text-muted mb-3">{{ __('Envoyés et publiés par le système, sans intervention. Les annonces que vous écrivez vous-même ne changent pas.') }}</p>
                <div class="space-y-4">
                    <div class="flex items-start justify-between gap-4">
                        <div><div class="text-sm font-medium">{{ __('Message de bienvenue') }}</div><p class="text-xs text-muted">{{ __('Envoyé dans la messagerie de chaque nouvel inscrit, au nom du compte administrateur principal.') }}</p></div>
                        <label class="toggle w-12 flex-shrink-0"><input type="hidden" name="settings[welcome_message_enabled]" value="0"><input type="checkbox" name="settings[welcome_message_enabled]" value="1" @checked($on('welcome_message_enabled')) aria-label="{{ __('Message de bienvenue') }}"><div class="toggle-track"></div><div class="toggle-thumb"></div></label>
                    </div>
                    <div>
                        <label class="text-sm font-medium" for="set-welcome_message">{{ __('Texte du message') }}</label>
                        <textarea id="set-welcome_message" name="settings[welcome_message]" rows="9" maxlength="2000" class="input-field mt-1" placeholder="{{ \App\Services\Bienvenue::TEXTE }}">{{ $v('welcome_message') }}</textarea>
                        <p class="text-xs text-muted mt-1">{{ __('Vide = le texte affiché en gris. {prenom} est remplacé par le prénom, {lien} par la page d\'installation.') }}</p>
                    </div>
                    <div class="flex items-start justify-between gap-4 border-t pt-4">
                        <div><div class="text-sm font-medium">{{ __('Meilleur membre de la semaine') }}</div><p class="text-xs text-muted">{{ __('Choisi d\'après les vues, les minutes regardées et le revenu des sept jours précédents, puis affiché en tête du fil.') }}</p></div>
                        <label class="toggle w-12 flex-shrink-0"><input type="hidden" name="settings[best_member_enabled]" value="0"><input type="checkbox" name="settings[best_member_enabled]" value="1" @checked($on('best_member_enabled')) aria-label="{{ __('Meilleur membre de la semaine') }}"><div class="toggle-track"></div><div class="toggle-thumb"></div></label>
                    </div>
                    <div class="grid sm:grid-cols-3 gap-4">
                        <div><label class="text-sm font-medium" for="set-best_member_day">{{ __('Jour') }}</label>
                            <select id="set-best_member_day" name="settings[best_member_day]" class="input-field mt-1">
                                @foreach([1 => __('Lundi'), 2 => __('Mardi'), 3 => __('Mercredi'), 4 => __('Jeudi'), 5 => __('Vendredi'), 6 => __('Samedi'), 7 => __('Dimanche')] as $n => $nom)
                                    <option value="{{ $n }}" @selected((int) $v('best_member_day', 3) === $n)>{{ $nom }}</option>
                                @endforeach
                            </select></div>
                        <div><label class="text-sm font-medium" for="set-best_member_hour">{{ __('Heure de parution') }}</label><input id="set-best_member_hour" type="number" min="0" max="23" name="settings[best_member_hour]" value="{{ $v('best_member_hour', 18) }}" class="input-field mt-1"><p class="text-xs text-muted mt-1">{{ __('0 à 23, heure d\'Abidjan') }}</p></div>
                        <div><label class="text-sm font-medium" for="set-best_member_duration">{{ __('Durée d\'affichage') }}</label><input id="set-best_member_duration" type="number" min="1" max="72" name="settings[best_member_duration]" value="{{ $v('best_member_duration', 6) }}" class="input-field mt-1"><p class="text-xs text-muted mt-1">{{ __('en heures') }}</p></div>
                    </div>
                    @if($meilleur)
                        <p class="text-sm">{{ __('Dernière parution') }} : <strong>{{ $meilleur->user?->full_name }}</strong> — {{ $meilleur->visible_from?->format('d/m/Y H:i') }}</p>
                    @endif
                </div>
            </div>

            @foreach(\App\Services\SiteConfig::SECTIONS as $sec => $titre)
            <div class="card card-body" id="cfg-{{ $sec }}">
                <div class="flex items-center justify-between mb-3 gap-2">
                    <h2 class="font-bold">{{ $titre }}</h2>
                    <button type="button" class="text-xs underline text-muted" @click="reset('{{ $sec }}')">{{ __('Remettre les valeurs par défaut') }}</button>
                </div>
                <div class="space-y-3">
                    @foreach(\App\Services\SiteConfig::CATALOG as $k => [$s2, $lib, $aide, $type, $path, $min, $max, $unit, $step])
                        @continue($s2 !== $sec)
                        <div class="grid sm:grid-cols-[1fr_11rem] gap-2 items-center">
                            <label class="text-sm" for="cfg-{{ $k }}">{{ $lib }}<span class="block text-xs text-muted">{{ $aide }}</span></label>
                            @if($type === 'bool')
                                <label class="toggle w-12 justify-self-start sm:justify-self-end"><input type="hidden" name="config[{{ $k }}]" value="0"><input id="cfg-{{ $k }}" type="checkbox" name="config[{{ $k }}]" value="1" @checked($config[$k]) aria-label="{{ $lib }}"><div class="toggle-track"></div><div class="toggle-thumb"></div></label>
                            @else
                                <div>
                                    <input id="cfg-{{ $k }}" type="number" name="config[{{ $k }}]" value="{{ $config[$k] }}" min="{{ $min }}" max="{{ $max }}" step="{{ $type === 'float' ? 'any' : 1 }}" class="input-field">
                                    <div class="text-xs mt-1">{!! $units($unit) !!} <span class="text-muted">{{ __('· défaut :') }} {{ $defaults[$k] }}</span></div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            @endforeach

            <div class="flex items-center gap-3 sticky bottom-20 md:bottom-4 card card-body py-3" style="flex-direction:row">
                <button class="btn-primary" :disabled="busy"><span x-show="!busy">{{ __('Enregistrer les paramètres') }}</span><span x-show="busy">{{ __('Enregistrement…') }}</span></button>
                <span x-show="msg" x-text="msg" class="text-sm" style="color:#16a34a"></span>
                <span x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></span>
            </div>
        </form>
    </div>

    <div class="card card-body mt-8">
        <h2 class="font-bold mb-2">{{ __('Dernières modifications') }}</h2>
        @forelse($recent as $log)
            <div class="text-sm py-1 border-b last:border-0">
                <span class="text-muted">{{ $log->created_at->format('d/m/Y H:i') }}</span> · {{ $log->user?->full_name ?? $log->user?->username ?? 'Système' }} :
                {{ collect(array_keys((array) data_get($log->metadata, 'changes', [])))->take(6)->implode(', ') ?: '—' }}
            </div>
        @empty
            <p class="text-sm text-muted">{{ __('Aucune modification enregistrée.') }}</p>
        @endforelse
    </div>
</div>
<script>
function settingsPage() {
    return {
        msg: '', err: '', busy: false,
        async send(url, body) {
            this.msg = ''; this.err = ''; this.busy = true;
            try {
                const r = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'X-HTTP-Method-Override': 'PUT' }, body });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.message || 'Erreur');
                return d;
            } catch (e) { this.err = e.message; return null; } finally { this.busy = false; }
        },
        async save(form) {
            const d = await this.send('{{ route('admin.settings.update') }}', new FormData(form));
            if (d) { this.msg = d.changed && d.changed.length ? 'Paramètres enregistrés (' + d.changed.length + ' modifié' + (d.changed.length > 1 ? 's' : '') + ').' : 'Aucun changement.'; }
        },
        async reset(section) {
            if (!confirm('Remettre cette section aux valeurs par défaut ?')) return;
            const fd = new FormData(); fd.append('section', section);
            this.msg = ''; this.err = '';
            const r = await fetch('{{ route('admin.settings.reset') }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json' }, body: fd });
            if (r.ok) location.reload(); else this.err = 'Réinitialisation impossible.';
        },
    };
}
</script>
@endsection
