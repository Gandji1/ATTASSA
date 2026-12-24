{{-- Navigation mobile et tablette : barre du bas (téléphone) + menu complet (toutes les fonctions).
     Sans cela, sous 1024 px, la barre latérale est masquée et aucune fonction n'est accessible.
     Attend $navLinks (défini dans layouts/app.blade.php). --}}
@php
    $me = auth()->user();
    $tabs = [
        ['route'=>'feed.index',    'name'=>'feed.index',        'icon'=>'home', 'label'=>__('app.feed'),        'match'=>'feed.*'],
        ['route'=>'reels.*',       'name'=>'reels.index',       'icon'=>'clapper', 'label'=>__('app.reels'),       'match'=>'reels.*'],
        ['route'=>'lives.*',       'name'=>'lives.index',       'icon'=>'radio', 'label'=>__('app.live'),        'match'=>'lives.*'],
        ['route'=>'marketplace.*', 'name'=>'marketplace.index', 'icon'=>'cart', 'label'=>__('app.marketplace'), 'match'=>'marketplace.*'],
        ['route'=>'friends.*',     'name'=>'friends.index',     'icon'=>'users', 'label'=>__('app.friends'),     'match'=>'friends.*', 'badge'=>$pendingFriends ?? 0],
    ];
    $account = [
        ['href'=>route('settings.index'),    'icon'=>'settings', 'label'=>__('app.settings')],
        ['href'=>route('creator.dashboard'), 'icon'=>'star', 'label'=>__('app.creator_studio'), 'route'=>'creator.*'],
        ['href'=>route('profile.activity'),  'icon'=>'list', 'label'=>__('app.activity_log')],
    ];
@endphp

{{-- Barre du bas (téléphone uniquement) --}}
@if(! View::hasSection('no_bottom_nav'))
<nav class="bottom-nav md:hidden" aria-label="{{ __('Navigation principale') }}" id="bottom-nav">
    @foreach($tabs as $tab)
    @continue(! \App\Http\Middleware\EnforceSiteSettings::routeEnabled($tab['route']))
    <a href="{{ route($tab['name']) }}" class="bottom-nav-item {{ request()->routeIs($tab['match']) ? 'active' : '' }}">
        <span class="bottom-nav-icon relative" aria-hidden="true"><x-icon :name="$tab['icon']" class="w-6 h-6" />@if(($tab['badge'] ?? 0) > 0)<i class="bottom-nav-badge">{{ $tab['badge'] > 9 ? '9+' : $tab['badge'] }}</i>@endif</span>
        <span>{{ $tab['label'] }}</span>
    </a>
    @endforeach
    <button type="button" class="bottom-nav-item" @click="$store.menu.open = true" aria-label="{{ __('Ouvrir le menu') }}" :aria-expanded="$store.menu.open" data-open-menu>
        <span class="bottom-nav-icon" aria-hidden="true"><x-icon name="menu" class="w-6 h-6" /></span>
        <span>{{ __('Menu') }}</span>
    </button>
</nav>
@endif

{{-- Menu complet --}}
<div x-data x-show="$store.menu.open" x-cloak
     x-effect="document.body.style.overflow = $store.menu.open ? 'hidden' : ''"
     @keydown.escape.window="$store.menu.open = false" id="menu-root">
    <div class="menu-drawer-backdrop" @click="$store.menu.open = false"
         x-transition.opacity.duration.150ms></div>
    <aside class="menu-drawer" role="dialog" aria-modal="true" aria-label="{{ __('Menu') }}"
           x-show="$store.menu.open"
           x-transition:enter="transition ease-out duration-200" x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
           x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full">
        <div class="flex items-center gap-3 p-3 border-b" style="border-color:var(--c-border);background:var(--c-card)">
            <a href="{{ route('profile.show', $me->username ?? $me->id) }}" class="flex items-center gap-3 min-w-0 flex-1" style="text-decoration:none;color:inherit">
                <img src="{{ $me->avatar_url }}" class="avatar avatar-lg" data-me-avatar alt="">
                <div class="min-w-0">
                    <div class="font-bold truncate-1">{{ $me->full_name }}</div>
                    <div class="text-xs text-muted">{{ __('Voir mon profil') }}</div>
                </div>
            </a>
            <button type="button" class="navbar-icon" style="color:var(--c-text);min-width:2.5rem;padding:.4rem" @click="$store.menu.open = false" aria-label="{{ __('Fermer le menu') }}">✕</button>
        </div>

        <div class="menu-drawer-body space-y-4">
            {{-- Recherche --}}
            <form action="{{ route('search.index') }}" method="GET" class="relative">
                <input type="search" name="q" placeholder="{{ __('app.search') }}…" class="input" style="padding-left:1rem" aria-label="{{ __('app.search') }}">
            </form>

            {{-- Toutes les fonctions --}}
            <div class="grid grid-cols-3 gap-2">
                @foreach($navLinks as $link)
                @continue(! \App\Http\Middleware\EnforceSiteSettings::routeEnabled($link['route']))
                <a href="{{ $link['href'] }}" class="menu-tile {{ request()->routeIs($link['route']) ? 'active' : '' }}">
                    <span class="menu-tile-icon" aria-hidden="true"><x-icon :name="$link['icon']" class="w-6 h-6" /></span>
                    <span>{{ $link['label'] }}</span>
                </a>
                @endforeach
                @foreach($account as $item)
                @continue(isset($item['route']) && ! \App\Http\Middleware\EnforceSiteSettings::routeEnabled($item['route']))
                <a href="{{ $item['href'] }}" class="menu-tile">
                    <span class="menu-tile-icon" aria-hidden="true"><x-icon :name="$item['icon']" class="w-6 h-6" /></span>
                    <span>{{ $item['label'] }}</span>
                </a>
                @endforeach
                @if($me->hasRole(['super-admin','admin','moderator']))
                <a href="{{ route('admin.dashboard') }}" class="menu-tile">
                    <span class="menu-tile-icon" aria-hidden="true"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ __('app.administration') }}</span>
                </a>
                @endif
            </div>

            {{-- Apparence --}}
            <section class="card card-body space-y-3">
                <h3 class="font-bold text-sm"><x-icon name="palette" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Couleur de l\'application') }}</h3>
                @include('partials.theme-picker')
            </section>

            {{-- Langue --}}
            <section class="card card-body space-y-2">
                <h3 class="font-bold text-sm">{{ __('app.language') }}</h3>
                <div class="flex gap-1.5">
                    @foreach(['fr'=>'🇫🇷 FR','en'=>'🇬🇧 EN','ar'=>'🇸🇦 AR'] as $code=>$label)
                    <form method="POST" action="{{ route('settings.language') }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="language" value="{{ $code }}">
                        <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors {{ app()->getLocale()===$code ? 'bg-primary text-white border-primary' : 'border-border hover:bg-hover' }}">{{ $label }}</button>
                    </form>
                    @endforeach
                </div>
            </section>

            <a href="{{ route('installer') }}" class="menu-tile" style="flex-direction:row;gap:.6rem" x-show="!$store.pwa.standalone" x-cloak>
                <span class="menu-tile-icon"><x-icon name="download" class="w-6 h-6" /></span><span>{{ __('Installer l\'application') }}</span>
            </a>

            <div class="px-1 text-xs text-muted">
                <a href="{{ route('community-standards') }}" class="hover:underline">{{ __('app.community_standards') }}</a> ·
                <a href="{{ route('terms') }}" class="hover:underline">{{ __('CGU') }}</a> ·
                <a href="{{ route('privacy') }}" class="hover:underline">{{ __('app.privacy') }}</a> ·
                <a href="{{ route('cookies') }}" class="hover:underline">{{ __('Cookies') }}</a>
                <p class="mt-1">© {{ date('Y') }} Attasa</p>
            </div>

            <form method="POST" action="{{ route('auth.logout') }}">
                @csrf
                <button type="submit" class="btn btn-ghost w-full" style="color:var(--c-danger)">{{ __('app.logout') }}</button>
            </form>
        </div>
    </aside>
</div>
