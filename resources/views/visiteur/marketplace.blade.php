@extends('layouts.app')
@section('title', 'Annonces – '.config('app.name'))
@section('description', 'Achetez et vendez près de chez vous : annonces de la communauté.')
@section('content')
<div class="max-w-5xl mx-auto px-3 sm:px-4 py-4 space-y-4">
    <div class="flex items-center justify-between gap-2">
        <h1 class="text-xl font-extrabold"><x-icon name="cart" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Annonces') }}</h1>
        <a href="{{ route('auth.register', ['next' => '/marketplace/create']) }}" class="btn btn-primary btn-sm">{{ __('Vendre un article') }}</a>
    </div>

    <form method="GET" action="{{ route('visiteur.marketplace') }}" x-data="{ open: {{ $category ? 'true' : 'false' }} }" class="space-y-2">
        <div class="flex gap-2">
            <input type="search" name="q" value="{{ $q }}" maxlength="100" class="input flex-1" placeholder="{{ __('Rechercher une annonce…') }}" aria-label="{{ __('Rechercher une annonce') }}">
            <button type="button" class="btn btn-ghost" @click="open=!open" :aria-expanded="open"><span x-text="open ? trad('Masquer') : trad('Filtres')">{{ __('Filtres') }}</span></button>
            <button class="btn btn-primary">{{ __('Chercher') }}</button>
        </div>
        <div x-show="open" x-cloak x-collapse class="flex flex-wrap gap-2">
            <select name="category" class="input" style="max-width:16rem" onchange="this.form.submit()">
                <option value="">{{ __('Toutes les catégories') }}</option>
                @foreach($categories as $k => $label)<option value="{{ $k }}" @selected($category === $k)>{{ __($label) }}</option>@endforeach
            </select>
            @if($category || $q !== '')<a href="{{ route('visiteur.marketplace') }}" class="btn btn-ghost">{{ __('Effacer') }}</a>@endif
        </div>
    </form>

    @if($listings->isEmpty())
        <x-empty icon="🛍️" :title="__('Aucune annonce pour ces critères')" :text="__('Élargissez votre recherche, ou publiez la première annonce.')" />
    @else
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
            @foreach($listings as $listing) @include('visiteur._annonce') @endforeach
        </div>
        <div>{{ $listings->links() }}</div>
    @endif
</div>
@endsection
