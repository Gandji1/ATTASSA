@extends('layouts.app')
@section('title', $profile->full_name)
@section('content')
<div class="max-w-4xl mx-auto">
    {{-- Couverture & Avatar --}}
    <div class="relative">
        <img src="{{ $profile->cover_url }}" alt="{{ __('Photo de couverture') }}" data-profile-cover class="w-full h-40 sm:h-64 object-cover sm:rounded-t-2xl">
        @if($is_owner)
        <label class="absolute bottom-3 right-3 btn-ghost text-sm cursor-pointer">
            <input type="file" class="hidden" accept="image/*" onchange="uploadProfileImage(this, 'cover')">
            <x-icon name="camera" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Modifier') }}
        </label>
        @endif
        <div class="absolute -bottom-16 left-6">
            <div class="relative">
                <img src="{{ $profile->avatar_url }}" class="avatar avatar-2xl border-4 shadow-lg" style="border-color:var(--c-card)" @if($is_owner) data-profile-avatar @endif>
                @if($is_owner)
                <label class="absolute bottom-1 right-1 w-8 h-8 bg-surface rounded-full flex items-center justify-center cursor-pointer border border-border shadow text-sm">
                    <input type="file" class="hidden" accept="image/*" onchange="uploadProfileImage(this, 'avatar')">
                    <x-icon name="camera" class="w-4 h-4" />
                </label>
                @endif
            </div>
        </div>
    </div>

    {{-- Infos & Actions --}}
    <div class="pt-[4.75rem] px-4 sm:px-6 pb-4 card rounded-t-none border-t-0">
        <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold flex items-center gap-2">
                    {{ $profile->full_name }}
                    @if($profile->is_verified)<span class="text-accent text-xl">✓</span>@endif
                </h1>
                @if($profile->bio)<p class="text-muted text-sm mt-1">{{ $profile->bio }}</p>@endif
                {{-- Abonnés, abonnements, amis : les trois chiffres du compte, chacun dans son cadre --}}
                @php $ident = $profile->username ?? $profile->id; @endphp
                <div class="grid grid-cols-3 gap-2 mt-3 text-center max-w-sm">
                    <a href="{{ route('profile.followers', $ident) }}" class="border rounded-2xl px-2 py-2 hover:bg-hover transition" style="border-color:var(--c-border)">
                        <b class="block text-lg leading-tight" data-followers-count="{{ $profile->id }}">{{ $followers_count }}</b>
                        <span class="text-xs text-muted">{{ __($followers_count > 1 ? 'abonnés' : 'abonné') }}</span>
                    </a>
                    <a href="{{ route('profile.following', $ident) }}" class="border rounded-2xl px-2 py-2 hover:bg-hover transition" style="border-color:var(--c-border)">
                        <b class="block text-lg leading-tight">{{ $following_count }}</b>
                        <span class="text-xs text-muted">{{ __($following_count > 1 ? 'abonnements' : 'abonnement') }}</span>
                    </a>
                    <a href="{{ route('profile.friends', $ident) }}" class="border rounded-2xl px-2 py-2 hover:bg-hover transition" style="border-color:var(--c-border)">
                        <b class="block text-lg leading-tight">{{ $friends_count ?? 0 }}</b>
                        <span class="text-xs text-muted">{{ __(($friends_count ?? 0) > 1 ? 'amis' : 'ami') }}</span>
                    </a>
                </div>
                @if($mutual_friends->count())<p class="text-sm text-muted mt-2">{{ $mutual_friends->count() }} ami{{ $mutual_friends->count()>1?'s':'' }} en commun</p>@endif
                {{-- Avatars amis communs --}}
                @if(isset($mutual_friends) && $mutual_friends->count())
                <div class="flex -space-x-2 mt-2">
                    @foreach($mutual_friends->take(5) as $mf)
                    <img src="{{ $mf->avatar_url }}" title="{{ $mf->full_name }}" class="avatar w-7 h-7 border-2 border-white">
                    @endforeach
                </div>
                @endif
            </div>
            {{-- Boutons d'action --}}
            <div class="flex items-center gap-2 flex-wrap" x-data="{menu:false}">
                @if($is_owner)
                    <a href="{{ route('profile.edit') }}" class="btn-ghost"><x-icon name="pencil" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Modifier le profil') }}</a>
                @else
                    @unless($is_blocked_by_me)
                    {{-- Un seul bouton : s'abonner. Deux abonnements croisés font une amitié. --}}
                    <x-follow-button :user="$profile" :following="$is_following" :follows-me="$follows_me" :friends="$is_friend" />
                    <button class="btn-ghost" onclick="act('/conversations/private','POST',{user_id:{{ $profile->id }}}).then(d=>window.location='/messages/'+d.conversation_id)"><x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Message') }}</button>
                    @endunless
                    <div class="relative">
                        <button class="btn-ghost" @click="menu=!menu" @click.outside="menu=false" aria-label="{{ __('Plus d\'options') }}">⋯</button>
                        <div x-show="menu" x-cloak class="absolute right-0 mt-1 w-56 bg-white rounded-lg shadow-lg border z-30 py-1 text-sm">
                            @if($is_blocked_by_me)
                                <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="act('/users/{{ $profile->id }}/unblock').then(()=>location.reload())"><x-icon name="lock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Débloquer') }}</button>
                            @else
                                @if($is_muted)
                                    <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="act('/users/{{ $profile->id }}/unmute').then(()=>location.reload())"><x-icon name="bell" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Réafficher dans mon fil') }}</button>
                                @else
                                    <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="act('/users/{{ $profile->id }}/mute').then(()=>{toast('Publications masquées de votre fil','success');location.reload()})"><x-icon name="bell-off" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Masquer de mon fil') }}</button>
                                @endif
                                <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="act('/users/{{ $profile->id }}/{{ $is_restricted ? 'unrestrict' : 'restrict' }}').then(()=>location.reload())">{{ $is_restricted ? 'Lever la restriction' : 'Restreindre' }}</button>
                                @if($friendship_status === 'friends')
                                    <a href="{{ route('friends.lists') }}" class="block px-3 py-2 hover:bg-gray-50"><x-icon name="list" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Gérer mes listes d\'amis') }}</a>
                                @endif
                                <button class="w-full text-left px-3 py-2 hover:bg-gray-50 text-red-600" onclick="if(confirm('Bloquer {{ e($profile->first_name) }} ? Vous ne serez plus amis ni abonnés.')) act('/users/{{ $profile->id }}/block').then(()=>window.location='/friends')"><x-icon name="ban" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Bloquer') }}</button>
                            @endif
                            <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="reportContent('App\\Models\\User',{{ $profile->id }})"><x-icon name="flag" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Signaler') }}</button>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        @include('profile._tabs')
    </div>

    {{-- Revenus et statistiques : visibles par le titulaire du compte seulement --}}
    @if(auth()->id() === $profile->id)
    @php
        $t = app(\App\Services\WatchTimeService::class)->totals($profile->id);
        $g = app(\App\Services\CreatorEarningsService::class)->followerProgress($profile->id, $profile->followers()->count());
        $nb = fn ($v) => number_format($v, 0, ',', ' ');
    @endphp
    <div class="card card-body mt-4" data-profile-gains>
        <h3 class="section-title mb-3"><x-icon name="wallet" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Mes revenus d\'abonnés') }}</h3>
        @include('creator._tuiles_abonnes', ['g' => $g])
        <a href="{{ route('creator.dashboard') }}#abonnes" class="btn-primary w-full mt-3 text-center">{{ __('Voir le détail') }}</a>
    </div>
    <div class="card card-body mt-4" data-profile-stats>
        <h3 class="section-title mb-3"><x-icon name="eye" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Mes statistiques') }}</h3>
        <div class="grid md:grid-cols-5 gap-3">
            @foreach([
                [__('Vidéos, reels et lives republiés'), 'md:col-span-2', 'grid-cols-2', [[$t['video_minutes'], __('minutes de visionnage')], [$t['video_views'], __('vues')]]],
                [__('Audios'), 'md:col-span-3', 'grid-cols-3', [[$t['audio_minutes'], __('minutes d\'écoute')], [$t['audio_plays'], __('écoutes')], [$t['audio_views'], __('vues')]]],
            ] as [$titre, $largeur, $colonnes, $cadres])
            <div class="{{ $largeur }}">
                <p class="text-sm font-semibold mb-1">{{ $titre }}</p>
                <div class="grid {{ $colonnes }} gap-2 text-center">
                    @foreach($cadres as [$valeur, $libelle])
                    <div class="border rounded-2xl px-2 py-2" style="border-color:var(--c-border)">
                        <b class="block text-lg leading-tight">{{ $nb($valeur) }}</b>
                        <span class="block text-xs leading-tight text-muted">{{ $libelle }}</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endforeach
        </div>
        <p class="text-xs text-muted mt-2">
            {{ __('Vos propres lectures ne sont jamais comptées.') }}
            @if($t['since']) {{ __('Les durées et les écoutes sont mesurées depuis le :date ; les vues, depuis toujours.', ['date' => $t['since']]) }} @endif
            <a href="{{ route('creator.dashboard') }}" class="text-primary font-semibold">{{ __('Mon espace créateur') }}</a>
        </p>
    </div>
    @endif

    {{-- Contenu --}}
    @if(!$can_view)
    <div class="card mt-4 text-center py-10">
        <svg class="w-16 h-16 mx-auto mb-4 text-muted opacity-40" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
        <h3 class="text-lg font-bold mb-1">{{ __('Profil privé') }}</h3>
        <p class="text-muted text-sm">Devenez ami(e) avec {{ $profile->first_name }} pour voir son profil.</p>
    </div>
    @else
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mt-4 px-0">
        {{-- Colonne gauche --}}
        <div class="lg:col-span-1 space-y-4">
            {{-- À propos résumé --}}
            <div class="card card-body">
                <h3 class="section-title">{{ __('À propos') }}</h3>
                @if($profile->current_city)<p class="text-sm flex items-center gap-2 mb-2"><x-icon name="building" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Vit à') }} <strong>{{ $profile->current_city }}</strong></p>@endif
                @if($profile->hometown)<p class="text-sm flex items-center gap-2 mb-2"><x-icon name="home" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Originaire de') }} <strong>{{ $profile->hometown }}</strong></p>@endif
                @if($work_education->count())
                    @foreach($work_education->take(2) as $we)
                    <p class="text-sm flex items-center gap-2 mb-2">
                        <x-icon :name="$we->type === 'work' ? 'briefcase' : 'graduation'" class="w-4 h-4" />
                        {{ $we->position_or_degree }} à <strong>{{ $we->organization }}</strong>
                    </p>
                    @endforeach
                @endif
                @if($is_owner)<a href="{{ route('profile.edit') }}" class="text-accent text-sm hover:underline">{{ __('+ Modifier les infos') }}</a>@endif
            </div>
            {{-- Highlights stories --}}
            @if(isset($story_highlights) && $story_highlights->count())
            <div class="card card-body">
                <h3 class="section-title">{{ __('Points forts') }}</h3>
                <div class="flex gap-3 overflow-x-auto no-scrollbar">
                    @foreach($story_highlights as $hl)
                    <div class="flex-shrink-0 text-center cursor-pointer" @click="$dispatch('open-highlight',{id:{{ $hl->id }}})">
                        <div class="w-14 h-14 rounded-full story-ring mx-auto mb-1 overflow-hidden">
                            <img src="{{ $hl->cover_url ?? $hl->stories->first()?->media_url ?? asset('images/default-avatar.svg') }}" class="w-full h-full object-cover">
                        </div>
                        <p class="text-xs truncate w-14">{{ $hl->title }}</p>
                    </div>
                    @endforeach
                </div>
            </div>
            <x-stories-viewer :stories="[]"/>
            @endif
        </div>

        {{-- Publications --}}
        <div class="lg:col-span-2 space-y-4">
            @if($is_owner)
            <div class="card card-body">
                <div class="flex items-center gap-3">
                    <img src="{{ auth()->user()->avatar_url }}" class="avatar avatar-md">
                    <button @click="$dispatch('open-create-post')" class="flex-1 text-left px-4 py-2 rounded-full text-muted bg-surface hover:bg-hover text-sm transition">
                        Quoi de neuf, {{ auth()->user()->first_name }} ?
                    </button>
                </div>
            </div>
            @endif
<div id="live-posts" class="space-y-4">
            @forelse($posts ?? [] as $post)
                @include('components.post-card', ['post' => $post])
            @empty
            <div class="card text-center py-10 text-muted">
                <p>{{ __('Aucune publication pour l\'instant.') }}</p>
            </div>
            @endforelse
</div>
<script>document.addEventListener('DOMContentLoaded', () => window.initLiveFeed && window.initLiveFeed({ kind: 'post', list: '#live-posts', url: '/feed/fresh', scope: 'user:{{ $profile->id }}', now: {{ now()->timestamp }}, poll: {{ (int) config('feed.poll_seconds', 45) }} }));</script>

            @if(isset($posts) && method_exists($posts, 'links'))
            <div>{{ $posts->links() }}</div>
            @endif
        </div>
    </div>
    @endif
</div>
@endsection
