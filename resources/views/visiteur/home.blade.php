@extends('layouts.app')
@section('title', config('app.name').' – Découvrez, partagez, vendez')
@section('description', 'Découvrez les publications, vidéos et bonnes affaires de la communauté — sans compte. Rejoignez gratuitement pour réagir, commenter et publier.')
@push('head')
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ config('app.name') }} – Découvrez, partagez, vendez">
    <meta property="og:description" content="Publications, vidéos et bonnes affaires de la communauté — sans compte, puis gratuitement avec un compte.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('icons/icon-512.png') }}">
@endpush
@section('content')
<div class="max-w-2xl mx-auto px-3 sm:px-4 py-4 space-y-4">

    {{-- Invitation --}}
    <section class="card overflow-hidden" style="background:linear-gradient(135deg,#FB923C,var(--c-primary),#E11D48);color:#fff;border:0">
        <div class="p-5 sm:p-6">
            <h1 class="text-xl sm:text-2xl font-extrabold leading-tight">Bienvenue sur {{ config('app.name') }}</h1>
            <p class="text-sm opacity-95 mt-1">Parcourez librement ce que la communauté partage. Créez un compte gratuit pour aimer, commenter, publier, vendre et discuter.</p>
            <div class="flex flex-wrap gap-2 mt-4">
                <a href="{{ route('auth.register') }}" class="btn" style="background:#fff;color:#111;font-weight:700">Créer un compte gratuit</a>
                <a href="{{ route('auth.login') }}" class="btn" style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.5)">Se connecter</a>
            </div>
        </div>
    </section>

    @include('visiteur._recherche', ['q' => ''])

    @if($tags->isNotEmpty())
    <div class="flex gap-2 overflow-x-auto pb-1 -mx-1 px-1" style="scrollbar-width:none">
        @foreach($tags as $t)
            <a href="{{ route('visiteur.search', ['q' => '#'.$t->name]) }}" class="badge badge-muted whitespace-nowrap" style="padding:.4rem .8rem">#{{ $t->name }}</a>
        @endforeach
    </div>
    @endif

    {{-- Bonnes affaires --}}
    @if($listings->isNotEmpty())
    <section>
        <div class="flex items-center justify-between mb-2">
            <h2 class="font-bold">🛒 Bonnes affaires</h2>
            <a href="{{ route('visiteur.marketplace') }}" class="text-sm text-primary font-semibold">Tout voir</a>
        </div>
        <div class="flex gap-3 overflow-x-auto pb-2 -mx-1 px-1" style="scrollbar-width:none">
            @foreach($listings as $listing)
                <div class="flex-shrink-0" style="width:9.5rem">@include('visiteur._annonce')</div>
            @endforeach
        </div>
    </section>
    @endif

    {{-- Publications --}}
    <h2 class="font-bold">🔥 À la une</h2>
    @if($posts->isEmpty())
        <x-empty icon="📰" title="Rien à afficher pour l'instant" text="Les premières publications publiques apparaîtront ici." href="{{ route('auth.register') }}" action="Créer un compte" />
    @else
    <div id="feed-list" class="space-y-4">
        @foreach($posts as $post)
            @include('components.post-card', ['post' => $post])
        @endforeach
    </div>
    @if($posts->hasMorePages())
    <div class="text-center mt-6" x-data="{loading:false, page:{{ $posts->currentPage()+1 }}, done:false, seen:@js($posts->pluck('id')->all())}"
         x-intersect="if(loading||done)return;loading=true;fetch('{{ route('visiteur.more') }}?page='+page,{headers:{'Accept':'application/json'}}).then(r=>r.json()).then(d=>{(d.data||[]).forEach(p=>{if(seen.includes(p.id))return;seen.push(p.id);const el=document.createElement('div');el.innerHTML=p.html||'';if(el.firstElementChild)document.getElementById('feed-list').appendChild(el.firstElementChild)});if(d.current_page>=d.last_page)done=true;else page=d.current_page+1;loading=false}).catch(()=>{loading=false})">
        <div x-show="!done" class="spinner spinner-sm mx-auto"></div>
        <a x-show="done" x-cloak href="{{ route('auth.register') }}" class="btn btn-primary">Rejoignez-nous pour en voir plus</a>
    </div>
    @endif
    @endif
</div>
@endsection
