@extends('layouts.app')
@section('title', __('app.name').' — '.__('app.feed'))
@section('content')

<div class="max-w-[42rem] mx-auto px-3 py-4">

    {{-- Annonce de la plateforme épinglée : tout en haut, c'est la première chose qu'on voit
         en arrivant, et elle y reste pendant toute la période programmée. --}}
    @if(! empty($epingle))
    <div class="mb-4">
        @include('components.post-card', ['post' => $epingle])
    </div>
    @endif

    <x-meilleur-membre />

    {{-- Recherche par mot-clé : publications, personnes, pages, groupes --}}
    <form action="{{ route('search.index') }}" method="GET" role="search" class="relative mb-4">
        <input type="hidden" name="type" value="posts">
        <svg class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-muted pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/></svg>
        <input type="search" name="q" maxlength="100" enterkeyhint="search" autocomplete="off" placeholder="{{ __('Rechercher un mot-clé, une personne, une page…') }}" aria-label="{{ __('Rechercher') }}"
               class="input-field w-full pl-12 pr-24 h-12 rounded-full shadow-sm">
        <button class="btn btn-primary btn-sm absolute right-1.5 top-1/2 -translate-y-1/2 rounded-full px-4">{{ __('Chercher') }}</button>
    </form>

    {{-- Lives en cours : repérables d'un coup d'œil, avant les stories --}}
    @if(($livesNow ?? collect())->count())
    <section class="feed-lives mb-4" aria-label="{{ __('En direct') }}" data-feed-lives>
        <div class="feed-lives-track">
            @foreach($livesNow as $lv)
            <a href="{{ route('lives.show', $lv) }}" class="feed-live" @if($lv->user_id !== auth()->id()) data-live-preview="{{ $lv->id }}" @endif @if($lv->thumbnail_url) style="background-image:url('{{ $lv->thumbnail_url }}')" @endif>
                <span class="live-badge">{{ __('● EN DIRECT') }}</span>
                <span class="feed-live-meta"><img src="{{ $lv->user->avatar_url }}" alt=""><b>{{ $lv->user->first_name }}</b><small><x-icon name="eye" class="inline-block w-[1em] h-[1em]" /> {{ number_format(max($lv->watching_count, 0)) }}</small></span>
            </a>
            @endforeach
        </div>
    </section>
    @endif

    {{-- Stories : cartes arrondies, photo ou vidéo en fond, avatar rond cerclé de dégradé --}}
    <section class="story-strip mb-4" aria-label="{{ __('Stories') }}">
        <div class="story-strip-track">
            {{-- Créer ma story --}}
            <a href="{{ route('stories.create') }}" class="story-card story-card-create" aria-label="{{ __('Créer une story') }}">
                <span class="story-create-photo" style="background-image:url('{{ auth()->user()->avatar_url }}')"></span>
                <span class="story-create-body">
                    <span class="story-create-plus" aria-hidden="true">+</span>
                    <span class="story-name">{{ __('Créer une story') }}</span>
                </span>
            </a>

            {{-- Stories des amis --}}
            @foreach($stories as $group)
            @php
                $st = $group['latest_story'];
                $type = $st['type'] ?? 'photo';
                $nom = !empty($group['is_me']) ? __('Ma story') : ($group['user']['first_name'] ?? '');
            @endphp
            <button type="button" class="story-card {{ $group['has_unseen'] ? '' : 'is-seen' }}" aria-label="Story de {{ $nom }}"
                    @click="$dispatch('open-story',{group:{{ $loop->index }},story:0})">
                @if($type === 'video' && ($st['media_url'] ?? null))
                    <video class="story-media" src="{{ $st['media_url'] }}#t=0.1" muted playsinline preload="metadata" tabindex="-1" aria-hidden="true"></video>
                    <span class="story-play" aria-hidden="true"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
                @elseif($type === 'text')
                    <span class="story-media story-text" style="background:{{ $st['background_color'] ?? 'var(--c-primary)' }};color:{{ $st['text_color'] ?? '#fff' }}">{{ \Illuminate\Support\Str::limit($st['text_content'] ?? '', 60) }}</span>
                @else
                    <img class="story-media" src="{{ $st['media_url'] ?? $group['user']['avatar_url'] ?? asset('images/default-avatar.svg') }}" alt="" loading="lazy">
                @endif
                <span class="story-shade" aria-hidden="true"></span>
                <span class="story-avatar {{ $group['has_unseen'] ? 'story-ring' : 'story-ring-seen' }}">
                    <img src="{{ $group['user']['avatar_url'] ?? asset('images/default-avatar.svg') }}" class="avatar" alt="" loading="lazy">
                </span>
                <span class="story-name">{{ $nom }}</span>
                @if(!empty($group['is_me']))
                    <span class="story-vues" data-mes-vues><x-icon name="eye" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $group['vues'] ?? 0 }}</span>
                @endif
            </button>
            @endforeach

            @if(empty($stories) || count($stories) === 0)
            <div class="story-card story-card-hint" role="note">
                <span class="story-hint-emoji" aria-hidden="true"><x-icon name="sparkles" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
                <span>{{ __('Les stories de vos amis apparaîtront ici. Elles restent 24 h.') }}</span>
            </div>
            @endif
        </div>
    </section>

    {{-- Story viewer global --}}
    <x-stories-viewer :stories="$stories"/>

    {{-- Boite création publication --}}
    <x-create-post-modal/>

    {{-- Sélecteur de vue feed --}}
    <div class="flex gap-2 mb-4">
        <a href="/?view=algo" class="btn {{ ($view ?? 'algo') === 'algo' ? 'btn-primary' : 'btn-ghost' }} btn-sm flex-1"><x-icon name="sparkles" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Pour vous') }}</a>
        <a href="/?view=chrono" class="btn {{ ($view ?? 'algo') === 'chrono' ? 'btn-primary' : 'btn-ghost' }} btn-sm flex-1"><x-icon name="clock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Récent') }}</a>
    </div>

    {{-- Sujets : Sport, Musique, Business… On touche un sujet et le fil ne montre plus que celui-là. --}}
    @if(! empty($sujets))
    <div class="flex gap-1.5 overflow-x-auto hide-scroll pb-1 mb-4">
        <a href="/?view={{ $view ?? 'algo' }}" class="quick-ask {{ empty($sujet) ? 'is-on' : '' }}" style="flex:none">{{ __('Tout') }}</a>
        @foreach($sujets as $cle => $nom)
        <a href="/?view={{ $view ?? 'algo' }}&sujet={{ $cle }}" class="quick-ask {{ ($sujet ?? null) === $cle ? 'is-on' : '' }}" style="flex:none">{{ __($nom) }}</a>
        @endforeach
    </div>
    @endif

    {{-- Fil des publications --}}
    <div id="feed-list" class="space-y-4">
        @forelse($posts as $post)
            @include('components.post-card', ['post' => $post])
            @if($loop->iteration === 4 && !empty($sponsored)) @include('components.sponsored', ['sponsored' => $sponsored]) @endif
        @empty
        <div class="card text-center py-16">
            <div class="text-6xl mb-4"><x-icon name="globe" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
            <h3 class="text-xl font-bold mb-2">{{ __('Bienvenue sur Attasa !') }}</h3>
            <p class="text-muted mb-6 max-w-xs mx-auto">{{ __('feed.no_feed') }}</p>
            <a href="{{ route('friends.index') }}" class="btn btn-primary"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Trouver des amis') }}</a>
        </div>
        @endforelse
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', () => window.initLiveFeed && window.initLiveFeed({ kind: 'post', list: '#feed-list', url: '/feed/fresh', now: {{ now()->timestamp }}, poll: {{ (int) config('feed.poll_seconds', 45) }} }));
    </script>

    {{-- Mesure des annonces : une impression est envoyée quand l'annonce est visible à moitié pendant 1 s --}}
    <script>
    (function(){
        const seen=new Set();
        const obs=new IntersectionObserver(es=>es.forEach(e=>{
            const el=e.target;
            if(e.isIntersecting&&e.intersectionRatio>=0.5){
                el._t=setTimeout(()=>{const k=el.dataset.adKind+el.dataset.adId;if(seen.has(k))return;seen.add(k);
                    fetch('/ads/'+el.dataset.adKind+'/'+el.dataset.adId+'/impression',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}});obs.unobserve(el)},1000);
            } else clearTimeout(el._t);
        }),{threshold:[0.5]});
        const scan=()=>document.querySelectorAll('.sponsored-item:not([data-obs])').forEach(el=>{el.dataset.obs=1;obs.observe(el)});
        scan();new MutationObserver(scan).observe(document.getElementById('feed-list'),{childList:true});
    })();
    </script>

    {{-- Pagination infinie --}}
    @if(method_exists($posts,'hasMorePages') && $posts->hasMorePages())
    <div id="feed-sentinel" class="text-center mt-6" x-data="{loading:false, page:{{ $posts->currentPage()+1 }}, done:false, seen:@js($posts->pluck('id')->all())}"
         x-intersect="if(loading||done)return;loading=true;fetch('/feed/more?view={{ $view ?? 'algo' }}&sujet={{ $sujet ?? '' }}&page='+page,{headers:{'Accept':'application/json'}}).then(r=>r.json()).then(d=>{(d.data||[]).forEach(p=>{if(p.id!=='ad'){if(seen.includes(p.id))return;seen.push(p.id)}const el=document.createElement('div');el.innerHTML=p.html||'';if(el.firstElementChild)document.getElementById('feed-list').appendChild(el.firstElementChild)});if(d.current_page>=d.last_page)done=true;else page=d.current_page+1;loading=false}).catch(()=>{loading=false})">
        <div x-show="loading" class="flex justify-center py-6">
            <div class="spinner" style="width:2rem;height:2rem;border-width:3px"></div>
        </div>
    </div>
    @endif

</div>

{{-- Sidebar droite --}}
@push('sidebar_right')
{{-- Tendances --}}
@php $tendances = \Illuminate\Support\Facades\Cache::remember('feed:trending-hashtags', 300, fn () => \App\Models\TrendingTopic::where('type', 'hashtag')->orderByDesc('count')->orderBy('topic')->limit(8)->get()); @endphp
@if($tendances->count())
<div class="card card-body mb-4" data-trending>
    <div class="section-header"><span class="section-title"><x-icon name="flame" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Tendances') }}</span></div>
    <div class="space-y-2">
        @foreach($tendances as $t)
        <a href="{{ route('hashtags.show', $t->topic) }}" class="flex items-center justify-between hover:bg-hover rounded-lg px-2 py-1">
            <span class="font-semibold text-sm">#{{ $t->topic }}</span>
            <span class="text-xs text-muted">{{ number_format($t->count, 0, ',', ' ') }} publication(s)</span>
        </a>
        @endforeach
    </div>
</div>
@endif
{{-- Suggestions d'amis --}}
@if(!empty($suggestions) && count($suggestions))
<div class="card card-body mb-4">
    <div class="section-header">
        <span class="section-title">{{ __('Personnes à connaître') }}</span>
        <a href="{{ route('friends.index') }}" class="section-action">{{ __('Voir tout') }}</a>
    </div>
    <div class="space-y-3">
        @foreach(array_slice($suggestions, 0, 5) as $s)
        <div class="suggest-row" data-suggest>
            <a href="/{{ $s['username'] ?? $s['id'] }}" class="relative flex-shrink-0" tabindex="-1" aria-hidden="true">
                <img src="{{ $s['avatar_url'] ?? asset('images/default-avatar.svg') }}" class="avatar avatar-lg" style="width:3rem;height:3rem" alt="" loading="lazy">
                @if($s['is_online'] ?? false)<span class="online-dot"></span>@endif
            </a>
            <div class="min-w-0 flex-1">
                <a href="/{{ $s['username'] ?? $s['id'] }}" class="font-semibold text-sm hover:underline block truncate">{{ $s['full_name'] ?? '' }}</a>
                <p class="text-xs text-muted truncate">{{ ($s['mutual_count'] ?? 0) > 0 ? $s['mutual_count'].' '.__('app.mutual_friends') : 'Suggestion pour vous' }}</p>
            </div>
            <button type="button" class="suggest-add" title="{{ __('S\'abonner') }}" aria-label="S'abonner à {{ $s['full_name'] ?? '' }}"
                    onclick="const b=this; b.disabled=true; fetch('/users/{{ $s['id'] }}/follow',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}}).then(r=>{ if(!r.ok) throw 0; b.textContent='✓'; b.classList.add('is-done'); b.title='Abonné'; }).catch(()=>{ b.disabled=false; })">＋</button>
        </div>
        @endforeach
    </div>
</div>
@endif

{{-- Anniversaires du jour --}}
@if(!empty($birthdays) && count($birthdays))
<div class="card card-body mb-4">
    <div class="flex items-center gap-2 mb-3">
        <span class="text-xl"><x-icon name="cake" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
        <span class="font-bold">{{ __('Anniversaires aujourd\'hui') }}</span>
    </div>
    @foreach($birthdays as $b)
    <div class="flex items-center gap-2 mb-2">
        <img src="{{ $b['avatar_url'] ?? asset('images/default-avatar.svg') }}" class="avatar avatar-sm">
        <div class="flex-1 min-w-0">
            <p class="text-sm font-semibold truncate-1">{{ $b['full_name'] ?? '' }}</p>
        </div>
        <button onclick="window.location='/messages?userId={{ $b['id'] }}'" class="btn btn-ghost btn-sm"><x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>
    </div>
    @endforeach
</div>
@endif

{{-- Événements à venir --}}
@if(!empty($upcomingEvents) && count($upcomingEvents))
<div class="card card-body">
    <div class="section-header mb-3">
        <span class="font-bold"><x-icon name="calendar" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Événements à venir') }}</span>
        <a href="{{ route('events.index') }}" class="section-action">{{ __('Voir') }}</a>
    </div>
    @foreach($upcomingEvents as $ev)
    <a href="/events/{{ $ev['slug'] ?? $ev->slug ?? '' }}" class="flex gap-2 mb-3 hover:bg-hover p-1 rounded-lg transition">
        <div class="w-10 h-10 bg-primary rounded-lg flex flex-col items-center justify-center text-white flex-shrink-0">
            <span class="text-[10px] font-bold leading-tight">{{ strtoupper(substr(\Illuminate\Support\Carbon::parse($ev['starts_at'] ?? now())->format('M'),0,3)) }}</span>
            <span class="text-sm font-black leading-tight">{{ \Illuminate\Support\Carbon::parse($ev['starts_at'] ?? now())->format('d') }}</span>
        </div>
        <div class="min-w-0">
            <p class="text-sm font-semibold truncate-1">{{ $ev['title'] ?? $ev->title ?? '' }}</p>
            <p class="text-xs text-muted">{{ $ev['going_count'] ?? 0 }} {{ __('participants') }}</p>
        </div>
    </a>
    @endforeach
</div>
@endif
@endpush

@endsection
