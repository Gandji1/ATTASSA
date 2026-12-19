{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Marketplace')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold">Marketplace</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('marketplace.index', ['tab'=>'saved']) }}" class="btn {{ $tab==='saved' ? 'btn-primary' : 'btn-ghost' }}">★ Enregistrées</a>
            <a href="{{ route('marketplace.seller') }}" class="btn btn-ghost">Mes annonces</a>
            <a href="{{ route('marketplace.orders') }}" class="btn btn-ghost">🛡️ Mes commandes</a>
            <a href="{{ route('marketplace.create') }}" class="btn btn-primary">+ Vendre un article</a>
        </div>
    </div>

    @php $filtresActifs = collect(['category','condition','location','price_min','price_max'])->contains(fn ($k) => request()->filled($k)) || (request('sort') && request('sort') !== 'relevant'); @endphp
    <form method="GET" class="card card-body mb-4 grid grid-cols-2 md:grid-cols-4 gap-2 items-end" x-data="{open: {{ $filtresActifs ? 'true' : 'false' }}}">
        @if($tab==='saved')<input type="hidden" name="tab" value="saved">@endif
        <input name="q" value="{{ request('q') }}" placeholder="🔍 Rechercher une annonce…" class="input col-span-2" enterkeyhint="search">
        <div class="col-span-2 flex gap-2 md:hidden">
            <button type="button" class="btn btn-ghost flex-1" @click="open=!open" x-text="open ? 'Masquer les filtres' : 'Filtres{{ $filtresActifs ? ' •' : '' }}'"></button>
            <button class="btn btn-primary flex-1">Rechercher</button>
        </div>
        <div class="col-span-2 grid grid-cols-2 gap-2 md:contents" :class="!open && 'max-md:hidden'">
            <select name="category" class="select" aria-label="Catégorie">
                <option value="">Catégorie</option>
                @foreach($categories as $k=>$l)<option value="{{ $k }}" @selected(request('category')===$k)>{{ $l }}</option>@endforeach
            </select>
            <select name="condition" class="select" aria-label="État">
                <option value="">État</option>
                @foreach($conditions as $k=>$l)<option value="{{ $k }}" @selected(request('condition')===$k)>{{ $l }}</option>@endforeach
            </select>
            <input name="location" value="{{ request('location') }}" placeholder="Lieu" class="input">
            <input name="price_min" type="number" min="0" inputmode="numeric" value="{{ request('price_min') }}" placeholder="Prix min" class="input">
            <input name="price_max" type="number" min="0" inputmode="numeric" value="{{ request('price_max') }}" placeholder="Prix max" class="input">
            <select name="sort" class="select" aria-label="Tri">@foreach($sorts as $k=>$l)<option value="{{ $k }}" @selected(request('sort','relevant')===$k)>{{ $l }}</option>@endforeach</select>
        </div>
        <button class="btn btn-primary hidden md:inline-flex justify-center">Filtrer</button>
    </form>

    <div class="flex gap-2 overflow-x-auto hide-scroll mb-5">
        <a href="{{ route('marketplace.index') }}" class="badge {{ request('category') ? 'badge-muted' : 'badge-primary' }}">Tout</a>
        @foreach($categories as $k=>$l)
        <a href="{{ route('marketplace.index', ['category'=>$k]) }}" class="badge {{ request('category')===$k ? 'badge-primary' : 'badge-muted' }} whitespace-nowrap">{{ $l }}</a>
        @endforeach
    </div>

    <div id="market-grid" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
        @forelse($listings as $l)
        <a href="{{ route('marketplace.show', $l) }}" data-listing-id="{{ $l->id }}" class="market-card card card-flush overflow-hidden block hover:shadow-lg transition">
            <div class="aspect-1-1 bg-hover" style="position:relative">
                <img src="{{ $l->first_image_url ?? '/images/placeholder.svg' }}" alt="" class="w-full h-full object-cover" loading="lazy">
                @if($l->status==='reserved')<span class="badge badge-warning" style="position:absolute;top:.5rem;left:.5rem">Réservé</span>@endif
            </div>
            <div class="p-3">
                <div class="market-price font-bold">{{ number_format($l->price, 0, ',', ' ') }} {{ $l->currency ?? 'XOF' }}</div>
                <div class="text-sm truncate-2">{{ $l->title }}</div>
                <div class="text-xs text-muted mt-1">{{ $l->location_name ?: $l->seller?->current_city }}</div>
            </div>
        </a>
        @empty
        <x-empty span="col-span-full" icon="🛍️" :title="$tab==='saved' ? 'Aucune annonce enregistrée' : 'Aucune annonce pour ces critères'" text="Élargissez votre recherche ou publiez la première annonce de votre ville." :href="route('marketplace.create')" action="Vendre un article"/>
        @endforelse
    </div>
    <div class="mt-6">{{ $listings->withQueryString()->links() }}</div>
</div>
@if(($tab ?? 'all') !== 'saved')
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => window.initLiveFeed && window.initLiveFeed({ kind: 'listing', list: '#market-grid', url: '/marketplace/fresh', after: {{ (int) \App\Models\MarketplaceListing::max('id') }}, poll: {{ (int) config('feed.poll_seconds', 45) }} }));
</script>
@endpush
@endif
@endsection
