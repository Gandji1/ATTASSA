@extends('layouts.app')
@section('no_back', true)
@section('title', 'Vidéos')
@section('content')
{{-- Environnement vidéo : plein écran, une vidéo par écran, on déroule et il n'y a que des vidéos. --}}
<div class="video-stage" data-video-stage>
    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('watch.index') }}"
       class="video-stage-retour" aria-label="{{ __('Retour') }}">
        <x-icon name="x" class="w-5 h-5" />
    </a>

    <button type="button" class="video-stage-son" x-data="{ son: false }"
            x-init="son = !!window.attasaVideoSon?.actif()"
            x-on:video-son.window="son = $event.detail.actif"
            x-on:click="window.attasaVideoSon?.basculer()"
            x-bind:aria-label="son ? 'Couper le son' : trad('Activer le son')">
        <x-icon name="volume-off" class="w-5 h-5" x-show="!son" />
        <x-icon name="volume" class="w-5 h-5" x-show="son" x-cloak />
    </button>

    @forelse($videos as $v)
    @php
        $video = collect($v->media ?? [])->first(fn ($m) => ($m->type ?? '') === 'video');
    @endphp
    @if($video)
    <section class="video-stage-item" id="video-{{ $v->id }}" data-view-post="{{ $v->id }}"
             @if($v->user_id === auth()->id()) data-mine="1" @endif>
        <video data-watch-post="{{ $v->id }}" src="{{ $video->url }}" poster="{{ $video->thumbnail_url ?? '' }}" playsinline loop preload="metadata"
               x-on:play.once="fetch('/posts/{{ $v->id }}/view',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}}).catch(()=>{})"></video>

        @if($va = $v->getAttributes()['video_actions'] ?? null)
        <x-video-actions :va="$va" :post="$v" variant="overlay" />
        @if($va['original'])<x-video-original :original="$va['original']" />@endif
        @endif

        <div class="video-stage-infos">
            <a href="{{ route('profile.show', $v->user->username) }}" class="flex items-center gap-2">
                <img src="{{ $v->user->avatar_url ?? '/images/default-avatar.svg' }}" alt="" class="w-9 h-9 rounded-full object-cover">
                <b class="text-sm">{{ $v->user->full_name }}</b>
            </a>
            @if($v->content)
            <p class="text-sm mt-2 line-clamp-3">{{ $v->content }}</p>
            @endif
            <a href="{{ route('posts.show', $v->id) }}" class="text-xs underline opacity-80 mt-2 inline-block">
                {{ __('Commentaires et réactions') }}
            </a>
        </div>
    </section>
    @endif
    @empty
    <section class="video-stage-item">
        <div class="text-center text-white px-6">
            <x-icon name="clapper" class="w-10 h-10 mx-auto mb-3 opacity-70" />
            <p class="font-semibold">{{ __('Aucune vidéo à dérouler pour l\'instant') }}</p>
            <a href="{{ route('watch.index') }}" class="btn btn-primary mt-4 inline-block">{{ __('Aller à Watch') }}</a>
        </div>
    </section>
    @endforelse
</div>
@endsection
