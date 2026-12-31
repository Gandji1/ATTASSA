<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme ?? 'orange' }}" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token"    content="{{ csrf_token() }}">
    <meta name="color-scheme"  content="light dark">
    @auth<meta name="auth-user-id" content="{{ auth()->id() }}"><meta name="auth-user-name" content="{{ auth()->user()->full_name }}">@endauth
    @guest<meta name="attasa-guest" content="1">@endguest
    <meta name="apple-mobile-web-app-capable"          content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="theme-color" content="{{ str_starts_with(auth()->user()?->theme ?? 'orange', 'dark') ? '#000000' : config('installers.theme_color') }}">
    <meta name="mobile-web-app-capable"                content="yes">
    <meta name="apple-mobile-web-app-title"            content="{{ config('app.name') }}">
    <link rel="manifest" href="/manifest.webmanifest">

    <title>@yield('title', __('app.name').' – '.config('app.name'))</title>
    <meta name="description" content="@yield('description', __('app.tagline'))">

    {{-- Favicon --}}
    <link rel="icon"             href="/favicon.svg" type="image/svg+xml">
    <link rel="icon"             href="/icons/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="alternate icon"   href="/favicon.ico">
    <link rel="apple-touch-icon" href="/images/apple-touch-icon.png">

    {{-- Open Graph --}}
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title"     content="@yield('og_title', config('app.name'))">
    <meta property="og:type"      content="website">

    {{-- Temps réel : la balise n'est rendue que si Reverb est configuré.
         Permet d'activer/désactiver le WebSocket sans recompiler le JavaScript. --}}
    @if(config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'))
    @php $rv = config('broadcasting.connections.reverb'); @endphp
    <meta name="reverb"
          data-key="{{ $rv['key'] }}"
          data-host="{{ ($rv['client']['host'] ?? null) ?: ($rv['options']['host'] ?? null) ?: request()->getHost() }}"
          data-port="{{ ($rv['client']['port'] ?? null) ?: ($rv['options']['port'] ?? null) ?: 8080 }}"
          data-scheme="{{ ($rv['client']['scheme'] ?? null) ?: ($rv['options']['scheme'] ?? null) ?: 'http' }}">
    @endif

    {{-- Traduction côté navigateur --}}
    <script>window.trad=function(s){return (window.__LANG&&window.__LANG[s])||s;};</script>
    @if(app()->getLocale() !== 'fr')<script src="{{ route('i18n.js', app()->getLocale()) }}"></script>@endif
    @auth<script src="/file-messages.js?v={{ @filemtime(public_path('file-messages.js')) }}" defer></script>@endauth
    @vite(['resources/css/app.css','resources/js/app.js'])
    <script>window.__mediaLimits=@js(\App\Services\MediaService::limits());</script>
    @auth<script>window.__defaultPrivacy=@js(auth()->user()->privacy_posts_default ?: 'public');</script>@endauth
    @stack('head')
</head>
<body @if(auth()->check() && auth()->user()->data_saver) data-econo="1" @endif class="h-full @auth @if(! View::hasSection('no_bottom_nav')) has-bottom-nav @endif @endauth" x-data x-init="$store.theme.init(); $store.notifications.init(); $store.messages.init()">

@auth
@php
// Demandes d'amis reçues et en attente : pastille sur l'icône Amis (une requête indexée par page)
$pendingFriends = (int) \App\Models\Friendship::where('receiver_id', auth()->id())->where('status', 'pending')->count();
$maDotation = (float) \App\Models\Wallet::where('user_id', auth()->id())->value('dotation_balance');
$navLinks = [
    ['route'=>'friends.*',     'href'=>route('friends.index'),      'icon'=>'users', 'label'=>__('app.friends')],
    ['route'=>'feed.saved',    'href'=>route('feed.saved'),         'icon'=>'star', 'label'=>__('Favoris')],
    ['route'=>'messages.*',    'href'=>route('messages.index'),     'icon'=>'message', 'label'=>__('app.messages')],
    ['route'=>'groups.*',      'href'=>route('groups.index'),       'icon'=>'users', 'label'=>__('app.groups')],
    ['route'=>'pages.*',       'href'=>route('pages.index'),        'icon'=>'file', 'label'=>__('app.pages')],
    ['route'=>'events.*',      'href'=>route('events.index'),       'icon'=>'calendar', 'label'=>__('app.events')],
    ['route'=>'lives.*',       'href'=>route('lives.index'),        'icon'=>'radio', 'label'=>__('app.live')],
    ['route'=>'stories.*',     'href'=>route('stories.index'),      'icon'=>'camera', 'label'=>__('app.stories')],
    ['route'=>'reels.*',       'href'=>route('reels.index'),        'icon'=>'clapper', 'label'=>__('app.reels')],
    ['route'=>'marketplace.*', 'href'=>route('marketplace.index'),  'icon'=>'cart', 'label'=>__('app.marketplace')],
    ['route'=>'jobs.*',        'href'=>route('jobs.index'),         'icon'=>'briefcase', 'label'=>__('app.jobs')],
    ['route'=>'watch.*',       'href'=>route('watch.index'),        'icon'=>'play-circle',  'label'=>__('app.watch')],
    ['route'=>'birthdays.*',   'href'=>route('birthdays.index'),    'icon'=>'cake', 'label'=>__('app.birthdays')],
    ['route'=>'games.*',       'href'=>route('games.index'),        'icon'=>'gamepad', 'label'=>__('app.games')],
    ['route'=>'wallet.index',  'href'=>route('wallet.index'),       'icon'=>'wallet', 'label'=>__('Attasa Pay')],
    ['route'=>'wallet.dotation','href'=>route('wallet.dotation'),   'icon'=>'gift', 'label'=>__('Dotation').' : '.number_format($maDotation, 0, ',', "\u{00A0}")."\u{00A0}F"],
    ['route'=>'ads.*',         'href'=>route('ads.dashboard'),      'icon'=>'megaphone', 'label'=>__('app.ads')],
];
@endphp
@endauth

{{-- ═══════════════════════════════════════════════════════════ --}}
{{-- NAVBAR                                                       --}}
{{-- ═══════════════════════════════════════════════════════════ --}}
<nav class="navbar" x-data="globalSearch()" id="main-navbar">
    {{-- Menu complet (tablette ; sur téléphone : onglet « Menu » de la barre du bas) --}}
    @auth
    <button type="button" class="navbar-icon hidden md:flex lg:hidden" style="min-width:2.5rem;padding:.4rem" @click="$store.menu.open = true" aria-label="{{ __('Ouvrir le menu') }}">
        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    @endauth

    {{-- Logo --}}
    <a href="{{ route('feed.index') }}" class="navbar-brand mr-2" aria-label="{{ config('app.name') }}">
        <svg width="28" height="28" viewBox="0 0 40 40" fill="none" class="inline mr-1.5" aria-hidden="true">
            <circle cx="20" cy="20" r="20" fill="white" fill-opacity=".22"/>
            <path d="M14 20h12M20 14v12" stroke="white" stroke-width="3" stroke-linecap="round"/>
            <circle cx="20" cy="20" r="6" stroke="white" stroke-width="2.5" fill="none"/>
        </svg>
        <span class="font-brand hidden sm:inline">{{ __('attasa') }}</span>
    </a>

    {{-- Barre de recherche --}}
    <div class="navbar-search relative hidden sm:block" @click.outside="showSuggestions=false">
        <svg class="navbar-search-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
            <circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>
        </svg>
        <input type="text"
               x-model="query"
               @input.debounce.300ms="fetchSuggestions()"
               @keydown.enter="goSearch()"
               @focus="if(query.length>1) showSuggestions=true"
               @keydown.escape="showSuggestions=false"
               placeholder="{{ __('app.search') }}…"
               class="navbar-search-input"
               autocomplete="off"
               aria-label="{{ __('app.search') }}">

        {{-- Suggestions dropdown --}}
        <div x-show="showSuggestions && ((suggestions.listings||[]).length || suggestions.users.length || suggestions.pages.length || suggestions.groups.length)"
             x-cloak class="search-suggestions" style="min-width:22rem">
            <div x-show="loading" class="flex justify-center py-4">
                <div class="spinner spinner-sm"></div>
            </div>
            <template x-if="!loading">
                <div>
 {{-- Produits Marketplace : toujours en premier --}}
                    <template x-for="l in (suggestions.listings||[])" :key="'l'+l.id">
                        <a :href="l.url" class="search-suggestion-item" @click="showSuggestions=false">
                            <img :src="l.image || '/images/default-page.svg'" class="avatar avatar-sm" style="border-radius:.5rem;object-fit:cover">
                            <div class="min-w-0">
                                <div class="font-semibold text-sm truncate" x-text="l.title"></div>
                                <div class="text-xs text-muted"><span x-text="l.price"></span> {{ __('· Marketplace') }}<span x-show="l.boosted"> {{ __('· Sponsorisé') }}</span></div>
                            </div>
                        </a>
                    </template>
                    {{-- Personnes --}}
                    <template x-for="u in suggestions.users" :key="u.id">
                        <a :href="'/'+u.username" class="search-suggestion-item" @click="showSuggestions=false">
                            <img :src="u.avatar_url || '/images/default-avatar.svg'" class="avatar avatar-sm">
                            <div>
                                <div class="font-semibold text-sm" x-text="u.first_name+' '+u.last_name"></div>
                                <div class="text-xs text-muted" x-show="u.mutual_count" x-text="u.mutual_count+' {{ __('app.mutual_friends') }}'"></div>
                            </div>
                            <div x-show="u.is_verified" class="verified-icon ml-auto">✓</div>
                        </a>
                    </template>
                    {{-- Pages --}}
                    <template x-for="p in suggestions.pages" :key="'p'+p.id">
                        <a :href="'/pages/'+p.slug" class="search-suggestion-item" @click="showSuggestions=false">
                            <img :src="p.avatar_url || '/images/default-avatar.svg'" class="avatar avatar-sm rounded-lg" style="border-radius:.5rem">
                            <div>
                                <div class="font-semibold text-sm" x-text="p.name"></div>
                                <div class="text-xs text-muted" x-text="p.category"></div>
                            </div>
                        </a>
                    </template>
                    {{-- Voir tous --}}
                    <div class="p-2 border-t" style="border-color:var(--c-border)">
                        <button @click="goSearch()" class="w-full text-center text-sm font-semibold py-1.5 rounded-lg hover:bg-hover transition-colors text-primary">
                            {{ __('app.see_all') }} «<span x-text="query"></span>»
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- Navigation centrale --}}
    @guest
    <div class="navbar-nav hidden md:flex">
        <a href="{{ route('feed.index') }}" class="navbar-icon {{ request()->routeIs('feed.index') ? 'active' : '' }}" data-tooltip="{{ __('app.feed') }}" aria-label="{{ __('app.feed') }}"><x-icon name="home" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </a>
        <a href="{{ route('visiteur.marketplace') }}" class="navbar-icon {{ request()->routeIs('visiteur.marketplace') ? 'active' : '' }}" data-tooltip="{{ __('app.marketplace') }}" aria-label="{{ __('app.marketplace') }}"><x-icon name="cart" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </a>
        <a href="{{ route('visiteur.videos') }}" class="navbar-icon {{ request()->routeIs('visiteur.videos') ? 'active' : '' }}" data-tooltip="Vidéos" aria-label="{{ __('Vidéos') }}"><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </a>
    </div>
    @endguest
    @auth
    <div class="navbar-nav hidden md:flex">
        @foreach([
            ['route'=>'feed.index',       'icon'=>'home',       'label'=>__('app.feed')],
            ['route'=>'reels.*',          'icon'=>'film',       'label'=>__('app.reels')],
            ['route'=>'marketplace.*',    'icon'=>'shop',       'label'=>__('app.marketplace')],
            ['route'=>'friends.*',        'icon'=>'friends',    'label'=>__('app.friends')],
            ['route'=>'groups.*',         'icon'=>'users',      'label'=>__('app.groups')],
            ['route'=>'watch.*',          'icon'=>'play',       'label'=>__('app.watch')],
            ['route'=>'games.*',          'icon'=>'game',       'label'=>__('app.games')],
        ] as $nav)
        @continue(! \App\Http\Middleware\EnforceSiteSettings::routeEnabled($nav['route']))
        <a href="{{ route(str_replace('.*','.index',$nav['route'])) }}"
           class="navbar-icon {{ request()->routeIs($nav['route']) ? 'active' : '' }}"
           data-tooltip="{{ $nav['label'] }}">
            @if($nav['icon']==='home')
            <svg class="w-6 h-6" fill="{{ request()->routeIs($nav['route'])?'currentColor':'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>
            @elseif($nav['icon']==='film')
            <svg class="w-6 h-6" fill="{{ request()->routeIs($nav['route'])?'currentColor':'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"/><line x1="7" y1="2" x2="7" y2="22"/><line x1="17" y1="2" x2="17" y2="22"/><line x1="2" y1="12" x2="22" y2="12"/><line x1="2" y1="7" x2="7" y2="7"/><line x1="17" y1="7" x2="22" y2="7"/><line x1="17" y1="17" x2="22" y2="17"/><line x1="2" y1="17" x2="7" y2="17"/></svg>
            @elseif($nav['icon']==='shop')
            <svg class="w-6 h-6" fill="{{ request()->routeIs($nav['route'])?'currentColor':'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2 9m5-9v9m4-9v9m5-9l2 9"/></svg>
            @elseif($nav['icon']==='friends')
            <svg class="w-6 h-6" fill="{{ request()->routeIs($nav['route'])?'currentColor':'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M19 8v6M22 11h-6"/></svg>
            @if($pendingFriends > 0)<span class="notif-badge" aria-label="{{ $pendingFriends }} demande(s) d'ami">{{ $pendingFriends > 9 ? '9+' : $pendingFriends }}</span>@endif
            @elseif($nav['icon']==='users')
            <svg class="w-6 h-6" fill="{{ request()->routeIs($nav['route'])?'currentColor':'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            @elseif($nav['icon']==='play')
            <svg class="w-6 h-6" fill="{{ request()->routeIs($nav['route'])?'currentColor':'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><polygon stroke-linecap="round" stroke-linejoin="round" points="5 3 19 12 5 21 5 3"/></svg>
            @else
            <svg class="w-6 h-6" fill="{{ request()->routeIs($nav['route'])?'currentColor':'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="15" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M16 2l-4 5-4-5"/></svg>
            @endif
        </a>
        @endforeach
    </div>
    @endauth

    {{-- Droite --}}
    <div class="flex items-center gap-1 ml-auto">
        @include('partials.net-status')
        {{-- Recherche (téléphone) --}}
        @auth
        <a href="{{ route('search.index') }}" class="navbar-icon sm:hidden" style="min-width:2.5rem;padding:.4rem" aria-label="{{ __('app.search') }}">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
        </a>
        @endauth
        {{-- Couleur de l'application (tablette / ordinateur ; sur téléphone : menu) --}}
        <div class="relative hidden sm:block" x-data="{open:false}" @click.outside="open=false" @keydown.escape="open=false">
            <button type="button" class="navbar-icon" style="min-width:2.5rem;padding:.4rem" @click="open=!open"
                    aria-label="{{ __('Couleur de l\'application') }}" data-tooltip="Couleur de l'application" :aria-expanded="open" id="theme-menu-button">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3a9 9 0 100 18c1.1 0 1.5-.8 1.5-1.5 0-.5-.3-.9-.5-1.2-.3-.4-.5-.8-.5-1.3 0-1 .8-1.5 1.5-1.5H16a5 5 0 005-5c0-4.4-4-8.5-9-8.5z"/><circle cx="7.5" cy="11" r="1" fill="currentColor"/><circle cx="10.5" cy="7" r="1" fill="currentColor"/><circle cx="15" cy="7.5" r="1" fill="currentColor"/></svg>
            </button>
            <div x-show="open" x-cloak class="dropdown-menu p-3 space-y-3" style="width:17rem;right:0;left:auto">
                <p class="font-bold text-sm"><x-icon name="palette" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Couleur de l\'application') }}</p>
                @include('partials.theme-picker')
                <button type="button" class="btn btn-ghost btn-sm w-full" @click="$store.theme.toggleDark()">
                    <span x-text="$store.theme.isDark() ? 'Passer en mode clair' : 'Passer en mode sombre'"></span>
                </button>
            </div>
        </div>

        @guest
        <a href="{{ route('visiteur.search') }}" class="navbar-icon sm:hidden" style="min-width:2.5rem;padding:.4rem" aria-label="{{ __('app.search') }}">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
        </a>
        <a href="{{ route('auth.login', ['next' => request()->getRequestUri()]) }}" class="btn btn-ghost btn-sm">{{ __('Connexion') }}</a>
        <a href="{{ route('auth.register', ['next' => request()->getRequestUri()]) }}" class="btn btn-primary btn-sm">{{ __('S\'inscrire') }}</a>
        @endguest

        {{-- Messages --}}
        @auth
        <a href="{{ route('messages.index') }}" class="navbar-icon relative" data-tooltip="{{ __('app.messages') }}">
            <svg class="w-6 h-6" fill="{{ request()->routeIs('messages.*')?'currentColor':'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
            </svg>
            <span x-data x-show="$store.messages.count>0" x-cloak class="notif-badge animate-notif-pop" aria-label="{{ __('Messages non lus') }}" x-text="$store.messages.count>99?'99+':$store.messages.count"></span>
        </a>

        {{-- Notifications --}}
        <div class="relative" x-data="{open:false}" @click.outside="open=false">
            <button class="navbar-icon" @click="open=!open;if(open)$store.notifications.opened()"
                    aria-label="{{ __('app.notifications') }}" data-tooltip="{{ __('app.notifications') }}">
                <svg class="w-6 h-6" fill="{{ request()->routeIs('notifications.*')?'currentColor':'none' }}" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
                <div x-show="$store.notifications.count>0"
                     class="notif-badge animate-notif-pop"
                     x-text="$store.notifications.count>99?'99+':$store.notifications.count"></div>
            </button>

            {{-- Dropdown notifications --}}
            <div x-show="open" x-cloak class="dropdown-menu" style="width:22rem;max-height:32rem;overflow-y:auto;right:0;left:auto">
                <div class="flex items-center justify-between px-4 py-3 border-b sticky top-0 bg-card z-10" style="border-color:var(--c-border)">
                    <span class="font-bold text-base">{{ __('app.notifications') }}</span>
                    <button @click="$store.notifications.markAllRead();open=false" class="text-xs font-semibold text-primary hover:underline">
                        {{ __('app.mark_all_read') }}
                    </button>
                </div>
                <template x-if="$store.notifications.items.length===0">
                    <div class="py-10 text-center text-muted">
                        <svg class="w-10 h-10 mx-auto mb-3 opacity-40" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        <p class="text-sm">{{ __('app.no_notifications') }}</p>
                    </div>
                </template>
                <template x-for="notif in $store.notifications.items" :key="notif.id">
                    <a :href="notif.url||'#'"
                       class="flex items-start gap-3 px-4 py-3 hover:bg-hover transition-colors"
                       :class="!notif.read_at?'bg-blue-50':''">
                        <img :src="notif.sender_avatar||'/images/default-avatar.svg'" class="avatar avatar-md flex-shrink-0">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm leading-snug" x-text="notif.message"></p>
                            <p class="text-xs text-muted mt-0.5" x-text="notif.created_at"></p>
                        </div>
                        <div x-show="!notif.read_at" class="w-2.5 h-2.5 rounded-full bg-primary flex-shrink-0 mt-1"></div>
                    </a>
                </template>
                <a href="{{ route('notifications.index') }}" class="block text-center py-3 text-sm font-semibold text-primary hover:bg-hover transition-colors border-t" style="border-color:var(--c-border)">
                    {{ __('app.see_all_notifications') }}
                </a>
            </div>
        </div>

        {{-- Menu profil --}}
        <div class="relative" x-data="{open:false}" @click.outside="open=false">
            <button @click="open=!open"
                    class="flex items-center rounded-full transition-all hover:ring-2 ring-white ring-offset-1 ring-offset-transparent ml-1"
                    aria-label="{{ __('Menu profil') }}" aria-expanded="open">
                <img src="{{ auth()->user()->avatar_url }}" alt="{{ auth()->user()->full_name }}" data-me-avatar
                     class="avatar avatar-md cursor-pointer" style="border-color:rgba(255,255,255,.5)">
            </button>

            <div x-show="open" x-cloak class="dropdown-menu" style="width:17rem;right:0;left:auto">
                {{-- Profil --}}
                <a href="{{ route('profile.show', auth()->user()->username ?? auth()->user()->id) }}"
                   class="flex items-center gap-3 p-3 hover:bg-hover transition-colors">
                    <img src="{{ auth()->user()->avatar_url }}" class="avatar avatar-lg" data-me-avatar>
                    <div class="min-w-0">
                        <div class="font-bold truncate-1">{{ auth()->user()->full_name }}</div>
                        <div class="text-sm text-muted">{{ '@'.auth()->user()->username }}</div>
                    </div>
                </a>
                <div class="dropdown-divider"></div>

                @foreach([
                    ['href'=>route('settings.index'),    'icon'=>'settings', 'label'=>__('app.settings')],
                    ['href'=>route('wallet.index'),      'icon'=>'wallet', 'label'=>'Attasa Pay', 'route'=>'wallet.*'],
                    ['href'=>route('wallet.dotation'),   'icon'=>'gift', 'label'=>__('Dotation').' : '.number_format($maDotation, 0, ',', "\u{00A0}")."\u{00A0}F", 'route'=>'wallet.*'],
                    ['href'=>route('creator.dashboard'), 'icon'=>'star', 'label'=>__('app.creator_studio'), 'route'=>'creator.*'],
                    ['href'=>route('ads.dashboard'),     'icon'=>'megaphone', 'label'=>__('app.ads_manager'), 'route'=>'ads.*'],
                    ['href'=>route('birthdays.index'),   'icon'=>'cake', 'label'=>__('app.birthdays')],
                    ['href'=>route('profile.activity'),  'icon'=>'list', 'label'=>__('app.activity_log')],
                ] as $item)
                @continue(isset($item['route']) && ! \App\Http\Middleware\EnforceSiteSettings::routeEnabled($item['route']))
                <a href="{{ $item['href'] }}" class="dropdown-item">
                    <x-icon :name="$item['icon']" class="w-5 h-5" />{{ $item['label'] }}
                </a>
                @endforeach

                @if(auth()->user()->hasRole(['super-admin','admin','moderator']))
                <div class="dropdown-divider"></div>
                <a href="{{ route('admin.dashboard') }}" class="dropdown-item">
                    <x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('app.administration') }}
                </a>
                @endif

                <div class="dropdown-divider"></div>

                {{-- Langue --}}
                <div class="px-3 py-2">
                    <p class="text-xs text-muted mb-1.5 font-semibold uppercase tracking-wide">{{ __('app.language') }}</p>
                    <div class="flex gap-1.5">
                        @foreach(['fr'=>'🇫🇷 FR','en'=>'🇬🇧 EN','ar'=>'🇸🇦 AR'] as $code=>$label)
                        <form method="POST" action="{{ route('settings.language') }}">
                            @csrf @method('PUT')
                            <input type="hidden" name="language" value="{{ $code }}">
                            <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors {{ app()->getLocale()===$code ? 'bg-primary text-white border-primary' : 'border-border hover:bg-hover' }}">{{ $label }}</button>
                        </form>
                        @endforeach
                    </div>
                </div>

                <div class="dropdown-divider"></div>
                <form method="POST" action="{{ route('auth.logout') }}">
                    @csrf
                    <button type="submit" class="dropdown-item danger w-full text-left">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                        {{ __('app.logout') }}
                    </button>
                </form>
            </div>
        </div>
        @endauth
    </div>
</nav>

{{-- ═══════════════════════════════════════════════════════════ --}}
{{-- LAYOUT PRINCIPAL                                             --}}
{{-- ═══════════════════════════════════════════════════════════ --}}
<div class="main-layout">

    {{-- SIDEBAR GAUCHE --}}
    <aside class="sidebar-left hidden lg:block">
        @guest
        <a href="{{ route('feed.index') }}" class="sidebar-link"><span><x-icon name="home" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ __('app.feed') }}</span></a>
        <a href="{{ route('visiteur.marketplace') }}" class="sidebar-link"><span><x-icon name="cart" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ __('app.marketplace') }}</span></a>
        <a href="{{ route('visiteur.videos') }}" class="sidebar-link"><span><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ __('Vidéos') }}</span></a>
        <a href="{{ route('visiteur.search') }}" class="sidebar-link"><span><x-icon name="search" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ __('app.search') }}</span></a>
        <div class="sidebar-divider"></div>
        <div class="p-3 rounded-xl text-sm" style="background:var(--c-hover)">
            <p class="font-bold mb-1">{{ __('Envie de participer ?') }}</p>
            <p class="text-muted text-xs mb-3">{{ __('Aimez, commentez, publiez, vendez et discutez avec la communauté.') }}</p>
            <a href="{{ route('auth.register', ['next' => request()->getRequestUri()]) }}" class="btn btn-primary btn-sm w-full">{{ __('Créer un compte gratuit') }}</a>
        </div>
        <div class="px-3 py-4 text-xs text-muted">
            <a href="{{ route('terms') }}" class="hover:underline">{{ __('Conditions') }}</a> · <a href="{{ route('privacy') }}" class="hover:underline">{{ __('Confidentialité') }}</a> · <a href="{{ route('cookies') }}" class="hover:underline">{{ __('Cookies') }}</a>
            <p class="mt-2">© {{ date('Y') }} Attasa</p>
        </div>
        @endguest
        @auth
        <a href="{{ route('profile.show', auth()->user()->username ?? auth()->user()->id) }}"
           class="sidebar-link mb-1" style="font-weight:700">
            <div class="avatar-online">
                <img src="{{ auth()->user()->avatar_url }}" class="avatar avatar-md" data-me-avatar>
            </div>
            <span class="truncate-1">{{ auth()->user()->full_name }}</span>
        </a>
        <div class="sidebar-divider"></div>


        @foreach($navLinks as $link)
        @continue(! \App\Http\Middleware\EnforceSiteSettings::routeEnabled($link['route']))
        <a href="{{ $link['href'] }}"
           class="sidebar-link {{ request()->routeIs($link['route']) ? 'active' : '' }}">
            <span class="w-6 flex items-center justify-center flex-shrink-0"><x-icon :name="$link['icon']" class="w-5 h-5" /></span>
            <span class="truncate-1">{{ $link['label'] }}</span>
        </a>
        @endforeach

        <div class="sidebar-divider"></div>
        <a href="{{ route('installer') }}" class="sidebar-link" x-data x-show="!$store.pwa.standalone" x-cloak><span class="w-6 flex items-center justify-center flex-shrink-0"><x-icon name="download" class="w-5 h-5" /></span><span class="truncate-1">{{ __('Installer l\'application') }}</span></a>
        <div class="px-3 py-2 text-xs text-muted">
            <a href="{{ route('community-standards') }}" class="hover:underline">{{ __('app.community_standards') }}</a> ·
            <a href="{{ route('terms') }}" class="hover:underline">{{ __('CGU') }}</a> ·
            <a href="{{ route('privacy') }}" class="hover:underline">{{ __('app.privacy') }}</a> ·
            <a href="{{ route('cookies') }}" class="hover:underline">{{ __('Cookies') }}</a> ·
            <a href="#" class="hover:underline" onclick="event.preventDefault();window.dispatchEvent(new Event('cookie-settings'))">{{ __('Mes choix') }}</a>
            <p class="mt-2">© {{ date('Y') }} Attasa</p>
        </div>
        @endauth
    </aside>

    {{-- CONTENU PRINCIPAL --}}
    <main class="main-content min-w-0">
        {{-- Alerts session --}}
        @if(session('success'))
        <div class="alert alert-success m-4 animate-slide-down">
            <span><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ session('success') }}</span>
        </div>
        @endif
        @if(session('error'))
        <div class="alert alert-error m-4 animate-slide-down">
            <span><x-icon name="x" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ session('error') }}</span>
        </div>
        @endif

        @unless(View::hasSection('plein_ecran')) @include('partials.announcements') @endunless

        @include('partials.retour')

        @yield('content')
    </main>

    {{-- SIDEBAR DROITE --}}
    <aside class="sidebar-right hidden xl:block">
        @stack('sidebar_right')
    </aside>
</div>

{{-- Invitations à monter sur scène dans un live en cours : visibles sur toutes les pages, tant qu'on n'a pas répondu --}}
@auth
@unless(request()->routeIs('lives.show', 'lives.create'))
@include('partials.live-invitations')
@endunless
@endauth

{{-- Navigation mobile / tablette : barre du bas + menu complet --}}
@auth
@include('partials.mobile-nav')
@endauth

{{-- Appels : lancement (événement start-call) et appel entrant --}}
@auth
<div x-data="callManager(@js(['direct' => (bool) config('services.livekit.direct', true), 'stun' => array_values(array_filter((array) config('services.livekit.stun', [])))]))" @start-call.window="start($event.detail)" @appel-ferme.window="fermerAppel($event.detail)">
    {{-- Appel entrant, en plein écran : photo, nom, Refuser à gauche, Décrocher à droite --}}
    <div x-show="incoming" x-cloak class="ap ap-entrant" role="alertdialog" aria-live="assertive">
        <div class="ap-entrant-qui">
            <p class="text-sm opacity-85" x-text="incoming?.type==='video' ? trad('Appel vidéo entrant…') : trad('Appel audio entrant…')"></p>
            <p class="text-2xl font-bold" x-text="incoming?.initiator?.name"></p>
            <img :src="incoming?.initiator?.avatar || '/images/default-avatar.svg'" alt="">
            <p class="text-xs font-semibold" x-show="muet" x-cloak>{{ __("Touchez l'écran pour entendre la sonnerie") }}</p>
        </div>
        {{-- Glisser le bouton vers le haut (ou le toucher) pour décrocher ou refuser --}}
        <div class="ap-entrant-bas">
            <p class="ap-glisser"><x-icon name="chevron-up" class="w-5 h-5" /> {{ __('Glissez vers le haut') }}</p>
            <div class="ap-entrant-choix">
                <button type="button" data-choix="non" @pointerdown="saisirChoix($event, 'non')" @pointermove="suivreChoix($event)" @pointerup="lacherChoix()" @pointercancel="annulerChoix()" @click="toucherChoix('non')">
                    <span class="ap-bouton ap-raccrocher" :style="{ transform: geste.quoi === 'non' ? `translateY(${geste.dy}px)` : '' }"><x-icon name="phone-hangup" class="w-7 h-7" /></span>{{ __('Refuser') }}</button>
                <button type="button" data-choix="oui" @pointerdown="saisirChoix($event, 'oui')" @pointermove="suivreChoix($event)" @pointerup="lacherChoix()" @pointercancel="annulerChoix()" @click="toucherChoix('oui')">
                    <span class="ap-bouton ap-decrocher" :style="{ transform: geste.quoi === 'oui' ? `translateY(${geste.dy}px)` : '' }"><span x-show="incoming?.type==='video'"><x-icon name="video" class="w-7 h-7" /></span><span x-show="incoming?.type!=='video'"><x-icon name="phone" class="w-7 h-7" /></span></span>{{ __('Décrocher') }}</button>
            </div>
        </div>
    </div>
    {{-- La conversation s'affiche par-dessus la page : aucun rechargement au moment de décrocher --}}
    <template x-if="appel">
        <div x-show="appelVisible" x-data="callRoom(appel)" data-superpose>
            @include('calls._ecran', ['duo' => true, 'retour' => null, 'rappel' => false])
        </div>
    </template>
</div>
@endauth

@guest
@include('partials.login-modal')
@endguest

{{-- Toast container (notifications temps réel) --}}
<div id="toast-container" class="toast-container" x-data></div>

@include('partials.cookie-consent')
@include('partials.pwa')
@auth @include('partials.push-prompt') @endauth
@auth @unless(View::hasSection('plein_ecran')) @include('partials.economie-prompt') @endunless @endauth
@auth @include('partials.post-stats-modal') @include('partials.viewers-panel') @endauth

{{-- Stacks globaux --}}
@stack('modals')
@stack('scripts')

@auth @include('partials.expressions') @endauth
@include('partials.icon-sprite')
</body>
</html>
