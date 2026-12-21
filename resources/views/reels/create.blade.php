@extends('layouts.app')
@section('title', $remixOf ? 'Remixer un reel' : 'Créer un reel')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6" x-data="reelCreate(@js(route('reels.store')))">
    <a href="{{ route('reels.index') }}" class="text-sm text-primary">← Reels</a>
    <h1 class="text-2xl font-bold mt-2 mb-4">{{ $remixOf ? 'Remixer un reel' : 'Créer un reel' }}</h1>

    @if($remixOf)
    <div class="card card-body mb-3 text-sm flex items-center gap-3">
        <video src="{{ $remixOf->video_url }}#t=0.5" class="w-16 rounded" preload="metadata" muted></video>
        <span>Remix du reel de <strong>{{ $remixOf->user->full_name }}</strong>. Son auteur sera prévenu et son reel crédité sous le vôtre.</span>
    </div>
    @endif

    <form class="card card-body space-y-3" enctype="multipart/form-data" x-on:submit.prevent="submit($el)">
        @if($remixOf)<input type="hidden" name="original_reel_id" value="{{ $remixOf->id }}">@endif
        <div>
            <label class="input-label">Vidéo (MP4, MOV ou WebM — 200 Mo et 3 min gardées au maximum)</label>
            <input type="file" name="video" accept="video/mp4,video/quicktime,video/webm" required class="input w-full" x-on:change="pick($event)">
            <p class="text-xs text-muted mt-1" x-show="duration" x-cloak>Durée de la vidéo : <span x-text="trimFmt(duration)"></span> · gardée : <b x-text="trimFmt(kept)"></b></p>
        </div>
        <div x-show="apercu" x-cloak>
            <div class="relative bg-black rounded-lg overflow-hidden" style="max-height:24rem;cursor:pointer" @click="trimToggle()">
                <video :src="apercu" playsinline preload="metadata" class="w-full object-contain" style="max-height:24rem"
                       @loadedmetadata="trimInit($el)" @timeupdate="trimTick($el)" @play="trim.playing=true" @pause="trim.playing=false" @ended="trim.playing=false"></video>
                <span x-show="!trim.playing" class="absolute inset-0 flex items-center justify-center pointer-events-none">
                    <span class="flex items-center justify-center rounded-full" style="width:3.6rem;height:3.6rem;background:rgba(0,0,0,.55);color:#fff"><x-icon name="play" class="w-7 h-7" /></span>
                </span>
            </div>
            @include('partials.trim-bar')
        </div>
        <div><label class="input-label">Légende</label><textarea name="content" rows="3" maxlength="2000" class="textarea w-full" placeholder="Ajoutez une légende, des #hashtags, des @mentions…"></textarea></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="input-label">Titre de la musique</label><input name="audio_name" class="input w-full" maxlength="255"></div>
            <div><label class="input-label">Artiste</label><input name="audio_artist" class="input w-full" maxlength="255"></div>
        </div>
        <div><label class="input-label">Qui peut voir ce reel ?</label>
            <select name="privacy" class="select w-full"><option value="public">Tout le monde</option><option value="friends">Mes amis</option><option value="only_me">Moi uniquement</option></select></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_remix" checked> Autoriser les autres à remixer ce reel</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_download" checked> Autoriser le téléchargement de la vidéo</label>
        <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
        <button class="btn btn-primary w-full" :disabled="envoi"><span x-text="envoi ? 'Publication…' : 'Publier'">Publier</span></button>
    </form>
</div>
@endsection
