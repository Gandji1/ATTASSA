{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Marketplace')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold">{{ __('Marketplace') }}</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('marketplace.index', ['tab'=>'saved']) }}" class="btn {{ $tab==='saved' ? 'btn-primary' : 'btn-ghost' }}"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Favoris') }}</a>
            <a href="{{ route('marketplace.seller') }}" class="btn btn-ghost">{{ __('Mes annonces') }}</a>
            <a href="{{ route('marketplace.orders') }}" class="btn btn-ghost"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Mes commandes') }}</a>
            <a href="{{ route('marketplace.create') }}" class="btn btn-primary">{{ __('+ Vendre un article') }}</a>
        </div>
    </div>

    @php $filtresActifs = collect(['category','condition','location','price_min','price_max'])->contains(fn ($k) => request()->filled($k)) || (request('sort') && request('sort') !== 'relevant'); @endphp
    <form method="GET" class="card card-body mb-4 space-y-2" x-data="{open: {{ $filtresActifs ? 'true' : 'false' }}}">
        @if($tab==='saved')<input type="hidden" name="tab" value="saved">@endif
        <div class="flex flex-wrap gap-2">
            <input name="q" value="{{ request('q') }}" placeholder="{{ __('Rechercher une annonce…') }}" class="input flex-1 min-w-[12rem]" enterkeyhint="search">
            <button type="button" class="btn btn-ghost" @click="open=!open" :aria-expanded="open" x-text="open ? trad('Masquer les filtres') : trad('Filtres') + '{{ $filtresActifs ? ' •' : '' }}'"></button>
            <button class="btn btn-primary">{{ __('Rechercher') }}</button>
        </div>
        <div x-show="open" x-cloak x-transition class="grid grid-cols-2 md:grid-cols-4 gap-2 pt-1">
            <select name="category" class="select" aria-label="{{ __('Catégorie') }}">
                <option value="">{{ __('Catégorie') }}</option>
                @foreach($categories as $k=>$l)<option value="{{ $k }}" @selected(request('category')===$k)>{{ __($l) }}</option>@endforeach
            </select>
            <select name="condition" class="select" aria-label="{{ __('État') }}">
                <option value="">{{ __('État') }}</option>
                @foreach($conditions as $k=>$l)<option value="{{ $k }}" @selected(request('condition')===$k)>{{ __($l) }}</option>@endforeach
            </select>
            <input name="location" value="{{ request('location') }}" placeholder="{{ __('Lieu') }}" class="input">
            <select name="sort" class="select" aria-label="{{ __('Tri') }}">@foreach($sorts as $k=>$l)<option value="{{ $k }}" @selected(request('sort','relevant')===$k)>{{ __($l) }}</option>@endforeach</select>
            <input name="price_min" type="number" min="0" inputmode="numeric" value="{{ request('price_min') }}" placeholder="{{ __('Prix min') }}" class="input">
            <input name="price_max" type="number" min="0" inputmode="numeric" value="{{ request('price_max') }}" placeholder="{{ __('Prix max') }}" class="input">
            <a href="{{ route('marketplace.index') }}" class="btn btn-ghost justify-center">{{ __('Effacer les filtres') }}</a>
        </div>
    </form>

    <div class="flex gap-2 overflow-x-auto hide-scroll mb-5">
        <a href="{{ route('marketplace.index') }}" class="badge {{ request('category') ? 'badge-muted' : 'badge-primary' }}">{{ __('Tout') }}</a>
        @foreach($categories as $k=>$l)
        <a href="{{ route('marketplace.index', ['category'=>$k]) }}" class="badge {{ request('category')===$k ? 'badge-primary' : 'badge-muted' }} whitespace-nowrap">{{ __($l) }}</a>
        @endforeach
    </div>

    <div id="market-grid" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
        @forelse($listings as $l)
        <a href="{{ route('marketplace.show', $l) }}" data-listing-id="{{ $l->id }}" class="market-card card card-flush overflow-hidden block hover:shadow-lg transition">
            <div class="aspect-1-1 bg-hover" style="position:relative">
                <img src="{{ $l->first_image_url ?? '/images/placeholder.svg' }}" alt="" class="w-full h-full object-cover" loading="lazy">
                @if($l->status==='reserved')<span class="badge badge-warning" style="position:absolute;top:.5rem;left:.5rem">{{ __('Réservé') }}</span>@endif
                @if($l->boosted ?? false)<span class="badge badge-muted" style="position:absolute;top:.5rem;right:.5rem;background:rgba(0,0,0,.65);color:#fff">{{ __('Sponsorisé') }}</span>@endif
            </div>
            <div class="p-3">
                <div class="market-price font-bold">{{ number_format($l->price, 0, ',', ' ') }} {{ $l->currency ?? 'XOF' }}</div>
                <div class="text-sm truncate-2">{{ $l->title }}</div>
                <div class="text-xs text-muted mt-1">{{ $l->location_name ?: $l->seller?->current_city }}</div>
            </div>
        </a>
        @empty
        <x-empty span="col-span-full" icon="🛍️" :title="$tab==='saved' ? 'Aucune annonce en favori' : __('Aucune annonce pour ces critères')" :text="__('Élargissez votre recherche ou publiez la première annonce de votre ville.')" :href="route('marketplace.create')" action="Vendre un article"/>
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
