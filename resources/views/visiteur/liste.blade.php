@extends('layouts.app')
@section('title', $titre.' – '.config('app.name'))
@section('description', $description)
@section('content')
<div class="max-w-2xl mx-auto px-3 sm:px-4 py-4 space-y-3" data-visiteur-liste>
    <h1 class="text-xl font-extrabold">{{ $titre }}</h1>
    <p class="text-sm text-muted">{{ $description }} {{ __('Créez un compte gratuit pour participer.') }}</p>
    @forelse($items as $it)
        <a href="{{ $it['url'] }}" class="card flex items-center gap-3 p-3 hover:shadow-md transition">
            <img src="{{ $it['image'] }}" alt="" loading="lazy" class="w-16 h-16 rounded-xl object-cover bg-gray-100 flex-shrink-0">
            <div class="min-w-0">
                <div class="font-semibold truncate">{{ $it['titre'] }}</div>
                <div class="text-sm text-muted truncate">{{ $it['sous'] }}</div>
            </div>
        </a>
    @empty
        <p class="text-muted text-center py-10">{{ $vide }}</p>
    @endforelse
</div>
@endsection
