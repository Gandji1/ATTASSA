@extends('layouts.app')
@section('title', $profile->full_name.' — Photos')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    @include('profile._mini')
    <div class="flex items-center justify-between mb-4">
        <h2 class="text-xl font-bold"><x-icon name="camera" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Photos de {{ $profile->first_name }}</h2>
        @if(isset($is_owner) && $is_owner)
        <button @click="$dispatch('open-post-modal')" class="btn btn-primary btn-sm">{{ __('+ Ajouter des photos') }}</button>
        @endif
    </div>
    @if($photos->isEmpty())
    <div class="card text-center py-12">
        <p class="text-5xl mb-3"><x-icon name="camera" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </p>
        <p class="text-muted">{{ __('Aucune photo publiée.') }}</p>
    </div>
    @else
    <div class="grid grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-2">
        @foreach($photos as $media)
        <div class="aspect-1-1 rounded-lg overflow-hidden cursor-pointer hover:opacity-90 transition group relative"
             onclick="window.open('{{ $media->url }}','_blank')">
            <img src="{{ $media->url }}" alt="" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition flex items-center justify-center">
                <svg class="w-8 h-8 text-white opacity-0 group-hover:opacity-100 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7"/>
                </svg>
            </div>
        </div>
        @endforeach
    </div>
    <div class="mt-6">{{ $photos->links() }}</div>
    @endif
</div>
@endsection
