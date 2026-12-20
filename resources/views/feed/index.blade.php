@extends('layouts.app')
@section('title', __('app.name').' — '.__('app.feed'))
@section('content')

<div class="max-w-[42rem] mx-auto px-3 py-4">

    {{-- Recherche par mot-clé : publications, personnes, pages, groupes --}}
    <form action="{{ route('search.index') }}" method="GET" role="search" class="relative mb-4">
        <input type="hidden" name="type" value="posts">
        <svg class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-muted pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/></svg>
        <input type="search" name="q" maxlength="100" enterkeyhint="search" autocomplete="off" placeholder="Rechercher un mot-clé, une personne, une page…" aria-label="Rechercher"
               class="input-field w-full pl-12 pr-24 h-12 rounded-full shadow-sm">
        <button class="btn btn-primary btn-sm absolute right-1.5 top-1/2 -translate-y-1/2 rounded-full px-4">Chercher</button>
    </form>

    {{-- Stories --}}
    <div class="card mb-4 p-3 overflow-hidden">
        <div class="flex gap-2 overflow-x-auto no-scroll pb-1 -mx-1 px-1">
            {{-- Ajouter ma story --}}
            <a href="{{ route('stories.create') }}" class="flex-shrink-0 w-24 group">
                <div class="relative w-24 h-36 rounded-2xl overflow-hidden" style="background:linear-gradient(160deg,#fed7aa,#fdba74 55%,#93c5fd)">
                    <img src="{{ auth()->user()->avatar_url }}" alt="" class="absolute inset-x-0 top-0 w-full h-[70%] object-cover">
                    <div class="absolute inset-x-0 bottom-0 h-[38%] flex items-end justify-center pb-2" style="background:var(--c-card)">
                        <span class="text-xs font-semibold">Créer</span>
                    </div>
                    <div class="absolute left-1/2 -translate-x-1/2 top-[58%] w-9 h-9 rounded-full bg-primary text-white flex items-center justify-center text-xl font-bold shadow-md border-[3px]" style="border-color:var(--c-card)">+</div>
                </div>
            </a>

            @if(empty($stories) || count($stories) === 0)
            <div class="flex-1 min-w-[10rem] self-center px-2 text-sm text-muted">
                <p class="font-semibold" style="color:var(--c-text)">Partagez un moment</p>
                <p>Une story reste visible 24 h pour vos amis. Celles de vos amis apparaîtront ici.</p>
            </div>
            @endif

            {{-- Stories des amis --}}
            @foreach($stories as $group)
            <div class="flex-shrink-0 w-24 cursor-pointer"
                 @click="$dispatch('open-story',{group:{{ $loop->index }},story:0})">
                <div class="relative">
                    <div class="relative w-24 h-36 rounded-2xl overflow-hidden">
                        <img src="{{ $group['latest_story']['media_url'] ?? $group['user']['avatar_url'] ?? asset('images/default-avatar.svg') }}"
                             class="w-full h-full object-cover"
                             loading="lazy">
                        <div class="absolute inset-0 bg-gradient-to-b from-black/30 to-black/50"></div>
                    </div>
                    <div class="absolute top-2 left-2">
                        <div class="{{ $group['has_unseen'] ? 'story-ring' : 'story-ring-seen' }}">
                            <img src="{{ $group['user']['avatar_url'] ?? asset('images/default-avatar.svg') }}"
                                 class="avatar avatar-sm" style="width:2rem;height:2rem">
                        </div>
                    </div>
                    <p class="absolute bottom-2 left-0 right-0 text-white text-[11px] font-semibold text-center px-1 truncate">
                        {{ !empty($group['is_me']) ? 'Ma story' : ($group['user']['first_name'] ?? '') }}
                    </p>
                </div>
            </div>
            @endforeach
        </div>
    </div>

    {{-- Story viewer global --}}
    <x-stories-viewer :stories="$stories"/>

    {{-- Boite création publication --}}
    <x-create-post-modal/>

    {{-- Sélecteur de vue feed --}}
    <div class="flex gap-2 mb-4">
        <a href="/?view=algo" class="btn {{ ($view ?? 'algo') === 'algo' ? 'btn-primary' : 'btn-ghost' }} btn-sm flex-1">✨ Pour vous</a>
        <a href="/?view=chrono" class="btn {{ ($view ?? 'algo') === 'chrono' ? 'btn-primary' : 'btn-ghost' }} btn-sm flex-1">🕐 Récent</a>
    </div>

    {{-- Fil des publications --}}
    <div id="feed-list" class="space-y-4">
        @forelse($posts as $post)
            @include('components.post-card', ['post' => $post])
            @if($loop->iteration === 4 && !empty($sponsored)) @include('components.sponsored', ['sponsored' => $sponsored]) @endif
        @empty
        <div class="card text-center py-16">
            <div class="text-6xl mb-4">🌍</div>
            <h3 class="text-xl font-bold mb-2">Bienvenue sur Attasa Book !</h3>
            <p class="text-muted mb-6 max-w-xs mx-auto">{{ __('feed.no_feed') }}</p>
            <a href="{{ route('friends.index') }}" class="btn btn-primary">👥 Trouver des amis</a>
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
         x-intersect="if(loading||done)return;loading=true;fetch('/feed/more?view={{ $view ?? 'algo' }}&page='+page,{headers:{'Accept':'application/json'}}).then(r=>r.json()).then(d=>{(d.data||[]).forEach(p=>{if(p.id!=='ad'){if(seen.includes(p.id))return;seen.push(p.id)}const el=document.createElement('div');el.innerHTML=p.html||'';if(el.firstElementChild)document.getElementById('feed-list').appendChild(el.firstElementChild)});if(d.current_page>=d.last_page)done=true;else page=d.current_page+1;loading=false}).catch(()=>{loading=false})">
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
    <div class="section-header"><span class="section-title">🔥 Tendances</span></div>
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
        <span class="section-title">Personnes à connaître</span>
        <a href="{{ route('friends.index') }}" class="section-action">Voir tout</a>
    </div>
    <div class="space-y-3">
        @foreach(array_slice($suggestions, 0, 5) as $s)
        <div class="flex items-center gap-3">
            <div class="avatar-online relative">
                <img src="{{ $s['avatar_url'] ?? asset('images/default-avatar.svg') }}"
                     class="avatar avatar-md" loading="lazy">
                @if($s['is_online'] ?? false)<div class="online-dot"></div>@endif
            </div>
            <div class="flex-1 min-w-0">
                <a href="/{{ $s['username'] ?? $s['id'] }}" class="font-semibold text-sm hover:underline truncate-1">{{ $s['full_name'] ?? '' }}</a>
                @if(($s['mutual_count'] ?? 0) > 0)
                <p class="text-xs text-muted">{{ $s['mutual_count'] }} {{ __('app.mutual_friends') }}</p>
                @endif
            </div>
            <button onclick="fetch('/friends/{{ $s['id'] }}/send',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.textContent='✓').then(()=>this.disabled=true)"
                    class="btn btn-ghost btn-sm text-accent border border-accent/20 hover:bg-accent/10 flex-shrink-0">
                + Ajouter
            </button>
        </div>
        @endforeach
    </div>
</div>
@endif

{{-- Anniversaires du jour --}}
@if(!empty($birthdays) && count($birthdays))
<div class="card card-body mb-4">
    <div class="flex items-center gap-2 mb-3">
        <span class="text-xl">🎂</span>
        <span class="font-bold">Anniversaires aujourd'hui</span>
    </div>
    @foreach($birthdays as $b)
    <div class="flex items-center gap-2 mb-2">
        <img src="{{ $b['avatar_url'] ?? asset('images/default-avatar.svg') }}" class="avatar avatar-sm">
        <div class="flex-1 min-w-0">
            <p class="text-sm font-semibold truncate-1">{{ $b['full_name'] ?? '' }}</p>
        </div>
        <button onclick="window.location='/messages?userId={{ $b['id'] }}'" class="btn btn-ghost btn-sm">💬</button>
    </div>
    @endforeach
</div>
@endif

{{-- Événements à venir --}}
@if(!empty($upcomingEvents) && count($upcomingEvents))
<div class="card card-body">
    <div class="section-header mb-3">
        <span class="font-bold">📅 Événements à venir</span>
        <a href="{{ route('events.index') }}" class="section-action">Voir</a>
    </div>
    @foreach($upcomingEvents as $ev)
    <a href="/events/{{ $ev['slug'] ?? $ev->slug ?? '' }}" class="flex gap-2 mb-3 hover:bg-hover p-1 rounded-lg transition">
        <div class="w-10 h-10 bg-primary rounded-lg flex flex-col items-center justify-center text-white flex-shrink-0">
            <span class="text-[10px] font-bold leading-tight">{{ strtoupper(substr(\Illuminate\Support\Carbon::parse($ev['starts_at'] ?? now())->format('M'),0,3)) }}</span>
            <span class="text-sm font-black leading-tight">{{ \Illuminate\Support\Carbon::parse($ev['starts_at'] ?? now())->format('d') }}</span>
        </div>
        <div class="min-w-0">
            <p class="text-sm font-semibold truncate-1">{{ $ev['title'] ?? $ev->title ?? '' }}</p>
            <p class="text-xs text-muted">{{ $ev['going_count'] ?? 0 }} participants</p>
        </div>
    </a>
    @endforeach
</div>
@endif
@endpush

@endsection
