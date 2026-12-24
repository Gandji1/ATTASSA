@extends('layouts.app')
@section('title','Watch')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6" x-data="{tab: ['feed','history','saved','playlists'].includes(location.hash.slice(1)) ? location.hash.slice(1) : 'feed'}" x-on:hashchange.window="if(['feed','history','saved','playlists'].includes(location.hash.slice(1))) tab = location.hash.slice(1)">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold">{{ __('Watch') }}</h1>
        <button class="btn btn-ghost" x-on:click="$dispatch('open-playlist-modal')">{{ __('+ Nouvelle playlist') }}</button>
    </div>

    <div class="tabs mb-5">
        @foreach(['feed'=>'Pour vous','history'=>'Historique','saved'=>'Favoris','playlists'=>'Playlists'] as $k=>$l)
        <a href="#{{ $k }}" :class="tab==='{{ $k }}' ? 'tab-item active' : 'tab-item'">{{ __($l) }}</a>
        @endforeach
    </div>

    {{-- Pour vous --}}
    <div x-show="tab==='feed'">
        @if($resume->isNotEmpty())
        <h2 class="text-lg font-bold mb-3">{{ __('Reprendre la lecture') }}</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5 mb-8" data-testid="resume">
            @foreach($resume as $h)@if($h->post)
            <div>@include('watch._card', ['video' => $h->post])<div class="h-1 bg-gray-200 rounded mt-1"><div class="h-1 bg-primary rounded" style="width:{{ min(100, (int) round($h->watched_seconds / max(1, $h->post->media->first()?->duration ?: 600) * 100)) }}%"></div></div></div>
            @endif @endforeach
        </div>
        @endif

        @if($videos->count())
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($videos as $video)@include('watch._card', ['video'=>$video])@endforeach
        </div>
        <div class="mt-6">{{ $videos->links() }}</div>
        @else
        <div class="card card-body text-center text-muted py-12">{{ __('Aucune vidéo de vos amis ou abonnements pour l\'instant.') }}</div>
        @endif

        @if($suggested->count())
        <h2 class="text-lg font-bold mt-8 mb-3">{{ __('Suggestions') }}</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($suggested as $video)@include('watch._card', ['video'=>$video])@endforeach
        </div>
        @endif
    </div>

    {{-- Historique --}}
    <div x-show="tab==='history'" x-cloak>
        @if($history->isNotEmpty())
        <div class="flex justify-end mb-3">
            <button class="btn btn-ghost btn-sm" x-on:click="if(confirm('Effacer tout l\'historique ?')) act('{{ route('watch.history.clear') }}','DELETE').then(()=>location.reload())">{{ __('Effacer l\'historique') }}</button>
        </div>
        @endif
        @forelse($history as $h)
            @if($h->post)
            <div class="card card-body flex gap-3 mb-3 items-center" id="hist-{{ $h->post_id }}">
                <div class="w-40 flex-shrink-0">@include('watch._card', ['video'=>$h->post])</div>
                <div class="text-sm text-muted flex-1">Vu {{ $h->updated_at->diffForHumans() }}@if($h->completed) · terminé @elseif($h->watched_seconds >= 5) · arrêté à {{ gmdate($h->watched_seconds >= 3600 ? 'G:i:s' : 'i:s', $h->watched_seconds) }}@endif</div>
                <button type="button" class="text-xs text-red-600 hover:underline" title="{{ __('Retirer de l\'historique') }}" x-on:click="act('{{ route('watch.history.remove', $h->post_id) }}','DELETE').then(()=>document.getElementById('hist-{{ $h->post_id }}').remove())">{{ __('Retirer') }}</button>
            </div>
            @endif
        @empty
            <div class="card card-body text-center text-muted py-10">{{ __('Aucune vidéo regardée pour l\'instant.') }}</div>
        @endforelse
    </div>

    {{-- Enregistrées --}}
    <div x-show="tab==='saved'" x-cloak>
        @if($saved->count())
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($saved as $s)@if($s->post)@include('watch._card', ['video'=>$s->post])@endif @endforeach
        </div>
        @else
        <div class="card card-body text-center text-muted py-10">{{ __('Aucune vidéo en favori.') }}</div>
        @endif
    </div>

    {{-- Playlists --}}
    <div x-show="tab==='playlists'" x-cloak>
        @if($playlists->count())
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($playlists as $pl)
            <a href="{{ route('watch.playlist', $pl) }}" class="card card-body hover:shadow-lg transition">
                <div class="font-semibold">{{ $pl->title }} @if($pl->privacy === 'private')<span class="text-xs text-muted"><x-icon name="lock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>@endif</div>
                <div class="text-sm text-muted">{{ $pl->videos_count }} vidéo(s) · {{ $pl->user->full_name }}</div>
                @if($pl->description)<p class="text-sm text-muted mt-1 truncate-2">{{ $pl->description }}</p>@endif
            </a>
            @endforeach
        </div>
        @else
        <div class="card card-body text-center text-muted py-10">{{ __('Aucune playlist.') }}</div>
        @endif
    </div>
</div>

{{-- Modale : nouvelle playlist --}}
<div x-data="{open:false, title:'', description:'', privacy:'public', err:''}"
     x-on:open-playlist-modal.window="open=true" x-show="open" x-cloak class="modal-backdrop" x-on:click.self="open=false">
    <div class="modal modal-md">
        <div class="modal-header"><h2 class="modal-title">{{ __('Nouvelle playlist') }}</h2><button class="btn-close" x-on:click="open=false">&times;</button></div>
        <form class="modal-body space-y-3" x-on:submit.prevent="act('{{ route('watch.playlists.store') }}','POST',{title,description,privacy},{silent:true}).then(d=>location.href='/watch/playlists/'+d.id).catch(e=>err=e.message)">
            <input x-model="title" class="input w-full" placeholder="{{ __('Titre de la playlist') }}" required maxlength="100">
            <textarea x-model="description" class="textarea w-full" rows="2" placeholder="{{ __('Description (optionnel)') }}" maxlength="500"></textarea>
            <select x-model="privacy" class="select w-full"><option value="public">{{ __('Publique') }}</option><option value="private">{{ __('Privée') }}</option></select>
            <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
            <button class="btn btn-primary w-full">{{ __('Créer') }}</button>
        </form>
    </div>
</div>
@endsection
