{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Watch')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6" x-data="{tab:'feed'}">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold">Watch</h1>
        <button class="btn btn-ghost" @click="$dispatch('open-playlist-modal')">+ Nouvelle playlist</button>
    </div>

    <div class="tabs mb-5">
        @foreach(['feed'=>'Pour vous','history'=>'Historique','saved'=>'Enregistrées','playlists'=>'Playlists'] as $k=>$l)
        <button class="tab" :class="tab==='{{ $k }}' ? 'tab-item active' : 'tab-item'" @click="tab='{{ $k }}'">{{ $l }}</button>
        @endforeach
    </div>

    {{-- Pour vous --}}
    <div x-show="tab==='feed'">
        @if($videos->count())
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($videos as $video)
                @include('watch._card', ['video'=>$video])
            @endforeach
        </div>
        <div class="mt-6">{{ $videos->links() }}</div>
        @else
        <div class="card card-body text-center text-muted py-12">Aucune vidéo de vos amis pour l'instant.</div>
        @endif

        @if($suggested->count())
        <h2 class="text-lg font-bold mt-8 mb-3">Suggestions</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($suggested as $video)
                @include('watch._card', ['video'=>$video])
            @endforeach
        </div>
        @endif
    </div>

    {{-- Historique --}}
    <div x-show="tab==='history'" x-cloak>
        <div class="flex justify-end mb-3">
            <button class="btn btn-ghost btn-sm" @click="if(window.confirm('Effacer tout l historique ?')) fetch('/watch/history',{method:'DELETE',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}}).then(()=>location.reload())">Effacer l'historique</button>
        </div>
        @forelse($history as $h)
            @if($h->post)
            <div class="card card-body flex gap-3 mb-3">
                <div class="w-40 flex-shrink-0">@include('watch._card', ['video'=>$h->post])</div>
                <div class="text-sm text-muted self-center">Vu {{ $h->updated_at->diffForHumans() }}</div>
            </div>
            @endif
        @empty
            <div class="card card-body text-center text-muted py-10">Aucune vidéo regardée pour l'instant.</div>
        @endforelse
    </div>

    {{-- Enregistrées --}}
    <div x-show="tab==='saved'" x-cloak>
        @if($saved->count())
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($saved as $s)
                @if($s->post)@include('watch._card', ['video'=>$s->post])@endif
            @endforeach
        </div>
        @else
        <div class="card card-body text-center text-muted py-10">Aucune vidéo enregistrée.</div>
        @endif
    </div>

    {{-- Playlists --}}
    <div x-show="tab==='playlists'" x-cloak>
        @if($playlists->count())
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($playlists as $pl)
            <a href="{{ route('watch.playlist', $pl) }}" class="card card-body hover:shadow-lg transition">
                <div class="font-semibold">{{ $pl->title }}</div>
                <div class="text-sm text-muted">{{ $pl->videos_count }} vidéo(s) · {{ $pl->user->full_name }}</div>
                @if($pl->description)<p class="text-sm text-muted mt-1 truncate-2">{{ $pl->description }}</p>@endif
            </a>
            @endforeach
        </div>
        @else
        <div class="card card-body text-center text-muted py-10">Aucune playlist.</div>
        @endif
    </div>
</div>

{{-- Modale : nouvelle playlist --}}
<div x-data="{open:false, title:'', description:'', privacy:'public', err:''}"
     @open-playlist-modal.window="open=true" x-show="open" x-cloak class="modal-backdrop" @click.self="open=false">
    <div class="modal modal-md">
        <div class="modal-header"><h2 class="modal-title">Nouvelle playlist</h2>
            <button class="btn-close" @click="open=false">&times;</button></div>
        <form class="modal-body space-y-3" @submit.prevent="
            fetch('/watch/playlists',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json','Content-Type':'application/json'},
            body:JSON.stringify({title:title,description:description,privacy:privacy})})
            .then(r=>r.ok?location.reload():r.json().then(d=>err=d.message||'Erreur'))">
            <input x-model="title" class="input w-full" placeholder="Titre de la playlist" required maxlength="100">
            <textarea x-model="description" class="textarea w-full" rows="2" placeholder="Description (optionnel)" maxlength="500"></textarea>
            <select x-model="privacy" class="select w-full"><option value="public">Publique</option><option value="private">Privée</option></select>
            <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
            <button class="btn btn-primary w-full">Créer</button>
        </form>
    </div>
</div>
@endsection
