@extends('layouts.app')
@section('title','Recherche' . ($q ? ' — '.$q : ''))
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">

    {{-- Barre de recherche principale --}}
    <form method="GET" action="/search" class="flex gap-2 mb-6">
        <div class="relative flex-1">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-muted pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>
            </svg>
            <input type="text" name="q" value="{{ $q }}" autofocus
                   placeholder="{{ __('Rechercher des personnes, pages, groupes…') }}"
                   class="input pl-11">
        </div>
        <button type="submit" class="btn btn-primary px-6">{{ __('Rechercher') }}</button>
    </form>

    {{-- Filtres de type --}}
    @if($q)
    <div class="flex gap-2 mb-6 overflow-x-auto no-scroll pb-1">
        @foreach(['all'=>'Tout','products'=>'Produits','people'=>'Personnes','pages'=>'Pages','groups'=>'Groupes','posts'=>'Publications','videos'=>'Vidéos','events'=>'Événements','jobs'=>'Emplois','hashtags'=>'Hashtags'] as $t=>$label)
        <a href="/search?q={{ urlencode($q) }}&type={{ $t }}"
           class="btn btn-sm flex-shrink-0 {{ $type===$t ? 'btn-primary' : 'btn-ghost' }}">{{ $label }}</a>
        @endforeach
    </div>
    @endif

    {{-- Mot-clé à caractère sexuel : on indique ce que l'on montre, ou comment l'activer --}}
    @if($q && ($motAdulte ?? false))
        @if($adulteActif ?? false)
        <div class="card card-body mb-4 flex items-start gap-3" data-adulte-actif>
            <x-icon name="eye" class="w-5 h-5 shrink-0 text-muted" />
            <p class="text-sm text-muted">{{ __('Les contenus réservés aux adultes sont') }} <b>{{ __('inclus') }}</b> {{ __('dans ces résultats, parce que vous les avez activés. Vous pouvez les retirer dans') }} <a href="{{ route('settings.index') }}" class="underline">{{ __('Paramètres') }}</a>.</p>
        </div>
        @else
        <div class="card card-body mb-4" data-adulte-bloque>
            <div class="flex items-start gap-3">
                <x-icon name="eye-off" class="w-5 h-5 shrink-0 text-muted" />
                <div class="min-w-0">
                    <p class="font-semibold text-sm">{{ __('Des contenus réservés aux adultes correspondent à cette recherche') }}</p>
                    <p class="text-sm text-muted mt-1">{{ __('Ils ne s\'affichent jamais publiquement. Pour les voir dans vos résultats, confirmez que vous avez 18 ans ou plus ; vous pourrez les désactiver à tout moment.') }}</p>
                    <form method="POST" action="{{ route('contenu-adulte.activer') }}" class="mt-3" id="form-adulte">
                        @csrf
                        <input type="hidden" name="retour" value="{{ url()->full() }}">
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('J\'ai 18 ans ou plus, afficher ces contenus') }}</button>
                    </form>
                </div>
            </div>

            {{-- Les contenus trouvés par ce mot-clé : masqués, ils s'ouvrent au toucher (après confirmation) --}}
            @if(($adulteCaches ?? 0) > 0)
                <p class="text-sm text-muted mt-4 mb-2">{{ $adulteCaches }} {{ \Illuminate\Support\Str::plural('contenu', $adulteCaches) }} {{ \Illuminate\Support\Str::plural('trouvé', $adulteCaches) }} {{ __('pour «') }} {{ $q }} {{ __('» — touchez pour afficher :') }}</p>
                <div class="grid grid-cols-3 gap-2" data-adulte-masques>
                    @for($i = 0; $i < min($adulteCaches, 6); $i++)
                        <button type="submit" form="form-adulte"
                                class="aspect-1-1 rounded-xl flex flex-col items-center justify-center gap-1.5 text-xs font-semibold border transition hover:border-primary"
                                style="border-color:var(--c-border);background:repeating-linear-gradient(45deg,var(--c-hover),var(--c-hover) 10px,var(--c-card) 10px,var(--c-card) 20px);color:var(--c-muted)">
                            <x-icon name="eye-off" class="w-6 h-6" />
                            <span>18+</span>
                        </button>
                    @endfor
                </div>
            @endif
        </div>
        @endif
    @endif

    @if(!$q)
    {{-- Historique de recherche --}}
    @if($history->count())
    <div class="card card-body mb-4">
        <div class="flex items-center justify-between mb-3">
            <h3 class="font-bold">{{ __('Recherches récentes') }}</h3>
            <button onclick="act('/search/history','DELETE').then(()=>location.reload()).catch(()=>{})" class="text-sm text-danger hover:underline">{{ __('Effacer') }}</button>
        </div>
        <div class="space-y-1">
            @foreach($history as $h)
            <a href="/search?q={{ urlencode($h->query) }}" class="flex items-center gap-3 p-2 rounded-lg hover:bg-hover transition">
                <svg class="w-4 h-4 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                <span class="text-sm">{{ $h->query }}</span>
            </a>
            @endforeach
        </div>
    </div>
    @endif
    <div class="card text-center py-12 text-muted">
        <svg class="w-16 h-16 mx-auto mb-4 opacity-30" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
        <p>{{ __('Recherchez des personnes, pages, groupes ou publications.') }}</p>
    </div>
    @else
    {{-- Résultats --}}
    @php $hasResults = collect($results)->flatten(1)->isNotEmpty() || ($adulteCaches ?? 0) > 0; @endphp
    @if(!$hasResults)
    <div class="card text-center py-12 text-muted">
        <p class="text-lg font-semibold mb-2">Aucun résultat pour «&nbsp;{{ $q }}&nbsp;»</p>
        <p class="text-sm">{{ __('Essayez avec des termes différents.') }}</p>
    </div>
    @endif

    {{-- Produits Marketplace : en premier plan --}}
    @if($results['listings']->count())
    <div class="card card-body mb-4" id="search-products">
        <div class="flex items-center justify-between mb-3">
            <h3 class="font-bold"><x-icon name="cart" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Produits sur Marketplace') }}</h3>
            <a href="{{ route('marketplace.index', ['q' => $q]) }}" class="text-sm text-primary">{{ __('Tout voir') }}</a>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
            @foreach($results['listings'] as $l)
            <a href="{{ route('marketplace.show', $l) }}" class="block rounded-xl overflow-hidden border hover:shadow-lg transition" style="border-color:var(--c-border)">
                <div class="relative" style="aspect-ratio:1/1;background:var(--c-hover)">
                    <img src="{{ $l->first_image_url ?? '/images/placeholder.svg' }}" alt="" class="w-full h-full object-cover" loading="lazy">
                    @if($l->boosted)<span class="badge" style="position:absolute;top:.4rem;right:.4rem;background:rgba(0,0,0,.65);color:#fff">{{ __('Sponsorisé') }}</span>@endif
                </div>
                <div class="p-2">
                    <div class="font-bold text-sm">{{ number_format((float) $l->price, 0, ',', ' ') }} {{ $l->currency ?? 'XOF' }}</div>
                    <div class="text-sm truncate">{{ $l->title }}</div>
                    <div class="text-xs text-muted truncate">{{ $l->location_name ?: $l->seller?->full_name }}</div>
                </div>
            </a>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Personnes --}}
    @if($results['users']->count())
    <div class="card card-body mb-4">
        <h3 class="font-bold mb-3"><x-icon name="user" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Personnes') }}</h3>
        <div class="space-y-3">
            @foreach($results['users'] as $u)
            <div class="flex items-center gap-3">
                <div class="avatar-online relative">
                    <img src="{{ $u['avatar_url'] }}" class="avatar avatar-md">
                    @if($u['is_online'] ?? false)<div class="online-dot"></div>@endif
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-1">
                        <a href="/{{ $u->username }}" class="font-semibold hover:underline truncate-1">{{ $u->full_name }}</a>
                        @if($u->is_verified)<span class="verified-icon text-[10px]">✓</span>@endif
                    </div>
                    <p class="text-xs text-muted">{{ '@'.$u->username }}</p>
                </div>
                <x-follow-button :user="$u" :following="auth()->user()?->isFollowing($u) ?? false" small />
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Pages --}}
    @if($results['pages']->count())
    <div class="card card-body mb-4">
        <h3 class="font-bold mb-3"><x-icon name="file" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Pages') }}</h3>
        <div class="space-y-3">
            @foreach($results['pages'] as $p)
            <div class="flex items-center gap-3">
                <img src="{{ $p->avatar_url }}" class="avatar avatar-md" style="border-radius:.625rem">
                <div class="flex-1 min-w-0">
                    <a href="/pages/{{ $p->slug }}" class="font-semibold hover:underline truncate-1">{{ $p->name }}</a>
                    <p class="text-xs text-muted">{{ $p->category }} · {{ number_format($p->followers_count) }} abonnés</p>
                </div>
                <button onclick="fetch('/pages/{{ $p->id }}/follow',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.textContent='✓ Suivi').then(()=>this.disabled=true)" class="btn btn-ghost btn-sm">{{ __('Suivre') }}</button>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Groupes --}}
    @if($results['groups']->count())
    <div class="card card-body mb-4">
        <h3 class="font-bold mb-3"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Groupes') }}</h3>
        <div class="space-y-3">
            @foreach($results['groups'] as $g)
            <div class="flex items-center gap-3">
                <img src="{{ $g->avatar_url }}" class="avatar avatar-md" style="border-radius:.625rem">
                <div class="flex-1 min-w-0">
                    <a href="/groups/{{ $g->slug }}" class="font-semibold hover:underline truncate-1">{{ $g->name }}</a>
                    <p class="text-xs text-muted">{{ ucfirst($g->privacy) }} · {{ number_format($g->members_count) }} membres</p>
                </div>
                <a href="/groups/{{ $g->slug }}" class="btn btn-ghost btn-sm">{{ __('Voir') }}</a>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Publications --}}
    @if($results['posts']->count() && in_array($type, ['all','posts']))
    <div class="mb-4">
        <h3 class="font-bold mb-3 px-1"><x-icon name="text" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Publications') }}</h3>
        <div class="space-y-4">
            @foreach($results['posts'] as $post)
                @include('components.post-card', ['post' => $post])
            @endforeach
        </div>
    </div>
    @endif

    {{-- Vidéos --}}
    @if($results['reels']->count())
    <div class="card card-body mb-4">
        <h3 class="font-bold mb-3"><x-icon name="video" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Vidéos') }}</h3>
        <div class="grid grid-cols-3 gap-2">
            @foreach($results['reels'] as $reel)
            <a href="{{ route('reels.index', ['start' => $reel->id]) }}" class="block rounded-lg overflow-hidden" style="background:var(--c-hover)">
                <img src="{{ $reel->thumbnail_url ?? asset('images/placeholder.svg') }}" alt="" class="w-full object-cover" style="aspect-ratio:9/16" loading="lazy">
                <span class="block text-[11px] p-1 truncate">{{ \Illuminate\Support\Str::limit(strip_tags($reel->post?->content ?? $reel->audio_name ?? 'Vidéo'), 30) }}</span>
            </a>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Événements --}}
    @if($results['events']->count())
    <div class="card card-body mb-4">
        <h3 class="font-bold mb-3"><x-icon name="calendar" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Événements') }}</h3>
        <div class="space-y-3">
            @foreach($results['events'] as $ev)
            <div class="flex items-center gap-3">
                <div class="min-w-0 flex-1">
                    <a href="{{ route('events.show', $ev->slug ?? $ev->id) }}" class="font-semibold hover:underline truncate-1">{{ $ev->title }}</a>
                    <p class="text-xs text-muted">{{ $ev->starts_at?->translatedFormat('d/m/Y à H:i') }}@if($ev->location_name) · {{ $ev->location_name }}@endif</p>
                </div>
                <a href="{{ route('events.show', $ev->slug ?? $ev->id) }}" class="btn btn-ghost btn-sm">{{ __('Voir') }}</a>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Emplois --}}
    @if($results['jobs']->count())
    <div class="card card-body mb-4">
        <h3 class="font-bold mb-3"><x-icon name="briefcase" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Offres d\'emploi') }}</h3>
        <div class="space-y-3">
            @foreach($results['jobs'] as $job)
            <div class="flex items-center gap-3">
                <div class="min-w-0 flex-1">
                    <a href="{{ route('jobs.show', $job->id) }}" class="font-semibold hover:underline truncate-1">{{ $job->title }}</a>
                    <p class="text-xs text-muted">{{ $job->page?->name ?? '' }}@if($job->location) · {{ $job->location }}@endif @if($job->is_remote) · à distance @endif</p>
                </div>
                <a href="{{ route('jobs.show', $job->id) }}" class="btn btn-ghost btn-sm">{{ __('Voir') }}</a>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Hashtags --}}
    @if($results['hashtags']->count())
    <div class="card card-body">
        <h3 class="font-bold mb-3">{{ __('# Hashtags') }}</h3>
        <div class="flex flex-wrap gap-2">
            @foreach($results['hashtags'] as $ht)
            <a href="/hashtag/{{ $ht->name }}" class="btn btn-ghost btn-sm">#{{ $ht->name }} <span class="text-muted ml-1">{{ number_format($ht->posts_count) }}</span></a>
            @endforeach
        </div>
    </div>
    @endif
    @endif
</div>
@endsection
