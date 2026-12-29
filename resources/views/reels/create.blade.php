@extends('layouts.app')
@section('no_back', true)
@php
    $titres = ['duet' => __('Duo'), 'stitch' => __('Collage'), 'sound' => __('Utiliser ce son'), 'normal' => $reply ? __('Répondre par une vidéo') : ($remixOf ? __('Remixer un reel') : __('Créer un reel'))];
    $cfg = [
        'storeUrl' => route('reels.store'), 'mode' => $mode,
        'originalId' => $original?->id ?? $remixOf?->id, 'originalUrl' => $original?->video_url, 'originalDuration' => (int) ($original?->duration ?? 0),
        'soundId' => $sound?->id, 'soundUrl' => $sound?->audio_url, 'soundDuration' => (int) ($sound?->duration ?? 0), 'soundTitle' => $sound?->title, 'soundArtist' => $sound ? ($sound->artist ?: $sound->user?->full_name) : null,
        'maxSecs' => $mode === 'duet' ? min(180, max(5, (int) $original->duration)) : 60,
        'layout' => 'side',
        'reply' => $reply,
    ];
@endphp
@section('title', $titres[$mode])
@section('content')
<div class="max-w-xl mx-auto px-4 py-6" x-data="reelStudio(@js($cfg))" x-on:beforeunload.window="stopStream()">
    @if(in_array($mode, ['normal', 'sound'], true) && ! $remixOf && ! $reply)
    <audio x-ref="snd" :src="cfg.soundUrl || null" preload="auto" class="hidden" data-studio-audio></audio>
    <audio x-ref="pickAudio" class="hidden" data-studio-audio></audio>
    {{-- Choisir une musique --}}
    <div x-show="picker.open" x-cloak class="fixed inset-0 flex items-end sm:items-center justify-center" style="z-index:120;background:rgba(0,0,0,.6)" x-on:keydown.escape.window="picker.open && closePicker()" data-music-picker>
        <div class="w-full sm:max-w-lg rounded-t-2xl sm:rounded-2xl overflow-hidden flex flex-col" style="background:var(--c-card,#fff);max-height:85vh" x-on:click.outside="closePicker()">
            <div class="flex items-center justify-between px-4 py-3 border-b shrink-0" style="border-color:var(--c-border)"><h3 class="font-bold">{{ __('Choisir une musique') }}</h3><button type="button" class="w-8 h-8 rounded-full hover:bg-hover" x-on:click="closePicker()" aria-label="{{ __('Fermer') }}">✕</button></div>
            <div class="px-4 pt-3 shrink-0"><input type="search" class="input-field" placeholder="{{ __('Rechercher un titre ou un artiste…') }}" x-model="picker.q" x-on:input.debounce.300ms="loadSounds()" data-music-search></div>
            <div class="flex gap-1.5 px-4 py-2 overflow-x-auto shrink-0">
                @foreach(['trend' => 'Tendances', 'library' => 'Bibliothèque', 'mine' => 'Mes sons', 'fav' => 'Favoris', 'new' => 'Récents'] as $k => $l)
                <button type="button" class="px-3 py-1 rounded-full border text-sm whitespace-nowrap" :class="picker.tab==='{{ $k }}' ? 'bg-primary text-white border-primary' : ''" x-on:click="setPickerTab('{{ $k }}')">{{ $l }}</button>
                @endforeach
            </div>
            <ul class="overflow-y-auto px-2 pb-3 divide-y" style="border-color:var(--c-border)" data-music-list>
                <li class="p-4 text-sm text-muted text-center" x-show="picker.loading">{{ __('Chargement…') }}</li>
                <li class="p-4 text-sm text-red-600 text-center" x-show="picker.err" x-text="picker.err"></li>
                <li class="p-4 text-sm text-muted text-center" x-show="!picker.loading && !picker.err && !picker.items.length">{{ __('Aucun son dans cette liste.') }}</li>
                <template x-for="s in picker.items" :key="s.id">
                    <li class="flex items-center gap-3 p-2">
                        <button type="button" class="w-10 h-10 rounded-full bg-primary/10 text-primary flex items-center justify-center shrink-0" x-on:click="togglePreviewSound(s)" :aria-label="picker.playing===s.id ? trad('Pause') : 'Écouter'"><span x-text="picker.playing===s.id ? '❚❚' : '▶'"></span></button>
                        <span class="min-w-0 flex-1"><b class="block truncate text-sm" x-text="s.title"></b><span class="text-xs text-muted truncate block" x-text="(s.artist || '') + (s.duration ? ' · ' + Math.floor(s.duration/60) + ':' + String(s.duration%60).padStart(2,'0') : '') + (s.uses ? ' · ' + s.uses + ' vidéo(s)' : '')"></span></span>
                        <button type="button" class="btn-primary text-sm shrink-0" x-on:click="chooseMusic(s)" data-pick-music>{{ __('Utiliser') }}</button>
                    </li>
                </template>
            </ul>
        </div>
    </div>
    @endif
    <a href="{{ route('reels.index') }}" class="text-sm text-primary">{{ __('← Reels') }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-4">{{ $titres[$mode] }}</h1>

    {{-- Le reel (ou le son) à partir duquel on crée --}}
    @if($reply)
    <div class="card card-body mb-3 text-sm">
        <p><b>{{ __('Réponse à un commentaire') }}</b> {{ __('de') }} <strong>{{ $reply['name'] }}</strong> {{ __('sur la publication de') }} {{ $reply['reelAuthor'] }}{{ __('. Son commentaire s\'affichera sur votre vidéo (vous pouvez le déplacer, le réduire ou le retirer), et il sera prévenu.') }}</p>
        <p class="mt-2 px-3 py-2 rounded-xl bg-surface italic break-words">« {{ $reply['text'] }} »</p>
    </div>
    @endif
    @if($mode === 'normal' && ! $remixOf && ! $reply)
    <div class="card card-body mb-3 text-sm space-y-2" data-music-card>
        <div class="flex items-center gap-3">
            <span class="flex items-center justify-center rounded-full bg-primary/10 text-primary shrink-0" style="width:2.6rem;height:2.6rem"><x-icon name="music" class="w-5 h-5" /></span>
            <span class="min-w-0 flex-1">
                <template x-if="!music"><span>{{ __('Envie d\'une musique de fond ? Ajoutez un son : il joue pendant que vous filmez et se mélange à votre voix.') }}</span></template>
                <template x-if="music"><span><b class="block truncate" x-text="music.title"></b><span class="text-muted" x-text="music.artist"></span></span></template>
            </span>
            <button type="button" class="btn-primary shrink-0" x-show="!music" x-on:click="openPicker()" data-add-music><x-icon name="music" class="w-4 h-4" /> {{ __('Ajouter') }}</button>
            <span class="flex gap-1 shrink-0" x-show="music" x-cloak>
                <button type="button" class="btn-ghost text-xs" x-on:click="openPicker()" data-change-music>{{ __('Changer') }}</button>
                <button type="button" class="btn-ghost text-xs text-red-600" x-on:click="removeMusic()" data-remove-music>{{ __('Retirer') }}</button>
            </span>
        </div>
        <p class="text-xs text-muted">{{ __('Pas encore de son ?') }} <a href="{{ route('sounds.index') }}" class="font-bold text-primary">{{ __('Découvrir les sons') }}</a> {{ __('ou') }} <a href="{{ route('sounds.index', ['tab' => 'mine']) }}" class="font-bold text-primary">{{ __('choisir parmi mes sons') }}</a> {{ __('(fichiers audio, vidéos, enregistrements).') }}</p>
    </div>
    @endif
    @if($remixOf)
    <div class="card card-body mb-3 text-sm flex items-center gap-3">
        <video src="{{ $remixOf->video_url }}#t=0.5" class="w-16 rounded" preload="metadata" muted></video>
        <span>{{ __('Remix du reel de') }} <strong>{{ $remixOf->user->full_name }}</strong>{{ __('. Son auteur sera prévenu et son reel crédité sous le vôtre.') }}</span>
    </div>
    @elseif($original)
    <div class="card card-body mb-3 text-sm flex items-center gap-3">
        @if($original->thumbnail_url)<img src="{{ $original->thumbnail_url }}" alt="" class="w-16 rounded">@else<video src="{{ $original->video_url }}#t=0.5" class="w-16 rounded" preload="metadata" muted></video>@endif
        <span>
            @if($mode === 'duet')<b>{{ __('Duo') }}</b> {{ $original->isFromAudio() ? __('avec l\'audio de') : __('avec le reel de') }} <strong>{{ $original->user->full_name }}</strong> : {{ $original->isFromAudio() ? __('son audio est joué pendant que vous vous filmez.') : __('sa vidéo est jouée pendant que vous vous filmez, côte à côte.') }}
            @else<b>{{ __('Collage') }}</b> {{ $original->isFromAudio() ? __(': gardez 1 à 5 secondes de l\'audio de') : __(': gardez 1 à 5 secondes du reel de') }} <strong>{{ $original->user->full_name }}</strong>, puis enchaînez avec votre vidéo.@endif
            Son auteur sera prévenu et son reel crédité sous le vôtre.
        </span>
    </div>
    @elseif($sound)
    <div class="card card-body mb-3 text-sm flex items-center gap-3">
        <span class="flex items-center justify-center rounded-full bg-primary/10 text-primary" style="width:2.6rem;height:2.6rem"><x-icon name="music" class="w-5 h-5" /></span>
        <span class="min-w-0"><b class="block truncate">{{ $sound->title }}</b><span class="text-muted">{{ $sound->artist ?: $sound->user->full_name }} · {{ $sound->uses_count }} vidéo(s)</span></span>
        <button type="button" class="btn-ghost text-xs ml-auto shrink-0" x-on:click="openPicker()" data-change-music>{{ __('Changer') }}</button>
    </div>
    @endif

    {{-- ÉTAPE 1 (collage) : l'extrait de la vidéo d'origine --}}
    @if($mode === 'stitch')
    <div class="card card-body mb-3" x-show="step==='segment'">
        <p class="font-semibold mb-2">{{ __('1. Choisissez l\'extrait à garder (5 secondes au plus)') }}</p>
        <div class="relative bg-black rounded-lg overflow-hidden" style="max-height:24rem;cursor:pointer" @click="trimToggle()">
            <video src="{{ $original->video_url }}" playsinline preload="metadata" class="w-full object-contain" style="max-height:24rem"
                   @loadedmetadata="trimInit($el)" @timeupdate="trimTick($el)" @play="trim.playing=true" @pause="trim.playing=false" @ended="trim.playing=false"></video>
            <span x-show="!trim.playing" class="absolute inset-0 flex items-center justify-center pointer-events-none">
                <span class="flex items-center justify-center rounded-full" style="width:3.6rem;height:3.6rem;background:rgba(0,0,0,.55);color:#fff"><x-icon name="play" class="w-7 h-7" /></span>
            </span>
        </div>
        @include('partials.trim-bar')
        <button type="button" class="btn btn-primary w-full mt-3" :disabled="!trim.dur" @click="segmentDone()">{{ __('Continuer : filmer ma partie') }}</button>
    </div>
    @endif

    {{-- ÉTAPE : filmer ou importer --}}
    <div class="card card-body mb-3" x-show="step==='capture'" x-cloak>
        <div class="flex items-center justify-between gap-2 mb-3 p-2 rounded-xl bg-surface text-sm" x-show="isSeq" x-cloak data-seq-banner>
            <span><b x-text="clips.length"></b> {{ __('déjà prête(s). La nouvelle prise s\'ajoute à la suite.') }}</span>
            <button type="button" class="btn btn-secondary btn-sm shrink-0" @click="toEdit()">{{ __('Revenir au montage') }}</button>
        </div>
        @if($mode === 'stitch')<p class="font-semibold mb-2">{{ __('2. Votre partie (') }} <span x-text="trimFmt(seg.end-seg.start)"></span> {{ __('de l\'original gardées )') }} <button type="button" class="text-primary text-sm ml-1" @click="back()">{{ __('modifier l\'extrait') }}</button></p>
        @elseif($mode === 'duet')<p class="font-semibold mb-2">{{ __('Filmez-vous pendant que la vidéo d\'origine joue') }}</p>
        @elseif($mode === 'sound')<p class="font-semibold mb-2">{{ __('Filmez-vous : le son choisi sera joué pendant l\'enregistrement') }}</p>
        @else<p class="font-semibold mb-2">{{ __('Filmez-vous ou importez une vidéo') }}</p>@endif

        {{-- Disposition du duo --}}
        @if($mode === 'duet')
        <div class="flex gap-2 mb-3 text-sm" role="group" aria-label="{{ __('Disposition') }}">
            @foreach(['side' => 'Côte à côte', 'stack' => 'Haut / bas', 'pip' => 'Réaction'] as $k => $l)
            <button type="button" class="btn btn-sm" :class="layout==='{{ $k }}' ? 'btn-primary' : 'btn-secondary'" @click="layout='{{ $k }}'">{{ $l }}</button>
            @endforeach
        </div>
        @endif

        {{-- Scène : caméra (et vidéo d'origine pour un duo) --}}
        <div x-show="cam.state !== 'idle' && cam.state !== 'error'" class="relative mx-auto bg-black rounded-lg overflow-hidden" :style="capStyle()" data-cam-stage>
            @if($mode === 'duet')<video x-ref="orig" src="{{ $original->video_url }}" playsinline preload="auto" :style="box('orig')"></video>@endif
            <video x-ref="cam" playsinline muted :style="camStyle()"></video>
            <div x-show="cam.grid" x-cloak class="absolute inset-0 pointer-events-none" style="z-index:2;background-image:linear-gradient(to right,transparent calc(33.33% - .5px),rgba(255,255,255,.55) calc(33.33% - .5px),rgba(255,255,255,.55) calc(33.33% + .5px),transparent calc(33.33% + .5px),transparent calc(66.66% - .5px),rgba(255,255,255,.55) calc(66.66% - .5px),rgba(255,255,255,.55) calc(66.66% + .5px),transparent calc(66.66% + .5px)),linear-gradient(to bottom,transparent calc(33.33% - .5px),rgba(255,255,255,.55) calc(33.33% - .5px),rgba(255,255,255,.55) calc(33.33% + .5px),transparent calc(33.33% + .5px),transparent calc(66.66% - .5px),rgba(255,255,255,.55) calc(66.66% - .5px),rgba(255,255,255,.55) calc(66.66% + .5px),transparent calc(66.66% + .5px))" data-grid></div>
            <div x-show="cam.state==='ready' || cam.state==='recording' || cam.state==='paused'" x-cloak class="absolute top-2 right-2 flex flex-col gap-2" style="z-index:4" data-cam-tools>
                <button type="button" class="flex items-center justify-center rounded-full text-white" style="width:2.4rem;height:2.4rem" :style="cam.grid ? 'background:#f97316' : 'background:rgba(0,0,0,.5)'" @click.stop="cam.grid=!cam.grid" aria-label="{{ __('Grille') }}" title="{{ __('Grille de cadrage') }}" data-tool-grid><x-icon name="grid" class="w-4 h-4" /></button>
                <button type="button" x-show="cam.hasTorch" x-cloak class="flex items-center justify-center rounded-full text-white" style="width:2.4rem;height:2.4rem" :style="cam.torch ? 'background:#eab308;color:#111' : 'background:rgba(0,0,0,.5)'" @click.stop="toggleTorch()" aria-label="{{ __('Lampe torche') }}" title="{{ __('Lampe torche') }}" data-tool-torch><x-icon name="bolt" class="w-4 h-4" /></button>
            </div>
            <div x-show="cam.zoomMax > cam.zoomMin && (cam.state==='ready' || cam.state==='recording' || cam.state==='paused')" x-cloak class="absolute left-3 right-3 bottom-2 flex items-center gap-2 text-white text-xs" style="z-index:4" data-cam-zoom>
                <span x-text="cam.zoom.toFixed(1) + '×'" style="min-width:2.2rem"></span>
                <input type="range" class="flex-1" :min="cam.zoomMin" :max="cam.zoomMax" :step="cam.zoomStep" :value="cam.zoom" @input="setZoom($event.target.value)" aria-label="{{ __('Zoom') }}">
            </div>
            <div x-show="cam.state==='countdown'" class="absolute inset-0 flex items-center justify-center" style="z-index:3;background:rgba(0,0,0,.35)">
                <span class="text-white font-bold" style="font-size:6rem" x-text="cam.count"></span>
            </div>
            <div x-show="cam.state==='recording' || cam.state==='paused'" class="absolute top-2 left-2 flex items-center gap-1 text-white text-xs font-semibold" style="z-index:3;background:rgba(0,0,0,.5);padding:.2rem .5rem;border-radius:999px">
                <span style="width:.55rem;height:.55rem;border-radius:50%" :class="cam.state==='paused' ? 'bg-yellow-400' : 'bg-red-500'"></span><span x-text="cam.state==='paused' ? 'Pause · ' + clock : clock"></span>
            </div>
        </div>
        <p x-show="cam.state==='error'" x-cloak x-text="cam.error" class="text-sm mb-2" style="color:#dc2626"></p>

        <div class="flex flex-wrap items-center justify-center gap-3 mt-3" x-show="cam.state==='ready' || cam.state==='recording' || cam.state==='paused' || cam.state==='countdown'">
            <button type="button" class="btn btn-secondary btn-sm" x-show="cam.state==='ready'" @click="flipCamera()"><x-icon name="flip" class="w-4 h-4" /> {{ __('Retourner') }}</button>
            <button type="button" class="btn btn-secondary btn-sm" x-show="cam.state==='ready'" @click="toggleMic()"><span x-show="cam.mic"><x-icon name="mic" class="w-4 h-4" /></span><span x-show="!cam.mic" x-cloak><x-icon name="mic-off" class="w-4 h-4" /></span> <span x-text="cam.mic ? 'Ma voix : oui' : 'Ma voix : non'"></span></button>
            <button type="button" aria-label="{{ __('Enregistrer') }}" x-show="cam.state==='ready'" @click="startRec()" class="flex items-center justify-center rounded-full" style="width:4rem;height:4rem;border:4px solid #fff;background:#ef4444;box-shadow:0 0 0 2px #ef4444"></button>
            <button type="button" class="btn btn-secondary btn-sm" x-show="cam.state==='recording'" @click="pauseRec()" data-rec-pause><x-icon name="pause" class="w-4 h-4" /> {{ __('Pause') }}</button>
            <button type="button" class="btn btn-secondary btn-sm" x-show="cam.state==='paused'" x-cloak @click="resumeRec()" data-rec-resume><x-icon name="play" class="w-4 h-4" /> {{ __('Reprendre') }}</button>
            <button type="button" aria-label="{{ __('Arrêter') }}" x-show="cam.state==='recording' || cam.state==='paused'" @click="stopRec()" class="flex items-center justify-center rounded-full" style="width:4rem;height:4rem;border:4px solid #fff;background:#ef4444;box-shadow:0 0 0 2px #ef4444"><x-icon name="stop" class="w-6 h-6 text-white" /></button>
            <button type="button" class="btn btn-secondary btn-sm" x-show="cam.state==='ready' || cam.state==='countdown'" @click="closeCamera()">{{ __('Annuler') }}</button>
        </div>
        <div class="flex items-center justify-center gap-2 mt-2 text-xs" x-show="cam.state==='ready'" data-timer>
            <span class="text-muted inline-flex items-center gap-1"><x-icon name="clock" class="w-3.5 h-3.5" /> {{ __('Minuteur') }}</span>
            @foreach([0 => 'Aucun', 3 => '3 s', 5 => '5 s', 10 => '10 s'] as $s => $l)
            <button type="button" class="px-2 py-0.5 rounded-full border" :class="cam.delay==={{ $s }} ? 'bg-primary text-white border-primary' : ''" @click="setDelay({{ $s }})">{{ $l }}</button>
            @endforeach
        </div>
        @if($mode !== 'duet')
        <div class="flex items-center justify-center gap-2 mt-2 text-xs" x-show="cam.state==='ready'">
            <span class="text-muted">{{ __('Durée maximale') }}</span>
            @foreach([15 => '15 s', 30 => '30 s', 60 => '60 s', 180 => '3 min'] as $s => $l)
            <button type="button" class="px-2 py-0.5 rounded-full border" :class="cam.max==={{ $s }} ? 'bg-primary text-white border-primary' : ''" @click="cam.max={{ $s }}">{{ $l }}</button>
            @endforeach
        </div>
        @endif
        {{-- Format : portrait ou paysage --}}
        <div class="flex items-center justify-center gap-2 mt-2 text-xs flex-wrap" x-show="cam.state==='ready' || cam.state==='idle' || cam.state==='error'" data-orientation>
            <span class="text-muted">{{ __('Format') }}</span>
            <button type="button" class="px-2.5 py-1 rounded-full border inline-flex items-center gap-1.5" :class="!isLand ? 'bg-primary text-white border-primary' : ''" @click="setOrient('portrait')" data-orient="portrait"><svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2"><rect x="7" y="2.5" width="10" height="19" rx="2"/></svg> {{ __('Portrait') }}</button>
            <button type="button" class="px-2.5 py-1 rounded-full border inline-flex items-center gap-1.5" :class="isLand ? 'bg-primary text-white border-primary' : ''" @click="setOrient('landscape')" data-orient="landscape"><svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2"><rect x="2.5" y="7" width="19" height="10" rx="2"/></svg> {{ __('Paysage') }}</button>
        </div>
        <p class="text-xs text-center mt-1" style="color:#b45309" x-show="orientMismatch" x-cloak data-orient-hint x-text="isLand ? 'Votre caméra filme en portrait : tournez votre téléphone sur le côté pour filmer en paysage.' : 'Votre caméra filme en paysage : tenez votre téléphone droit pour filmer en portrait.'"></p>
        <p class="text-xs text-muted text-center mt-1" x-show="!fixedCanvas && (cam.state==='idle' || cam.state==='error')">{{ __('Une vidéo importée garde son format d\'origine.') }}</p>
        <div class="flex items-center justify-center gap-2 mt-2 text-xs flex-wrap" x-show="cam.state==='ready' || cam.state==='idle' || cam.state==='error'" data-quality>
            <span class="text-muted">{{ __('Qualité') }}</span>
            <template x-for="(q, k) in qualities" :key="k"><button type="button" class="px-2 py-0.5 rounded-full border" :class="quality===k ? 'bg-primary text-white border-primary' : ''" @click="setQuality(k)" x-text="q.label"></button></template>
            <span class="text-muted" x-show="cam.res && cam.state==='ready'" x-text="'Caméra : ' + cam.res"></span>
        </div>
        @if($mode === 'sound' || ($mode === 'normal' && ! $remixOf && ! $reply))
        <div class="mt-3 text-sm" x-show="isSound && (cam.state==='ready' || cam.state==='idle' || cam.state==='error')" x-cloak>
            <label class="input-label">{{ __('Début de la musique :') }} <b x-text="trimFmt(soundStart)"></b></label>
            <input type="range" min="0" :max="Math.max(0, cfg.soundDuration - 3)" step="1" x-model.number="soundStart" class="w-full">
        </div>
        @endif

        <div class="flex flex-col sm:flex-row gap-2 mt-3" x-show="cam.state==='idle' || cam.state==='error'">
            <button type="button" class="btn btn-primary flex-1" @click="openCamera()"><x-icon name="camera" class="w-4 h-4" /> {{ __('Filmer') }}</button>
            <button type="button" class="btn btn-secondary flex-1" @click="$refs.file.click()" data-import><x-icon name="upload" class="w-4 h-4" /> {{ __('Importer vidéos et photos') }}</button>
        </div>
        <input type="file" x-ref="file" multiple accept="video/mp4,video/quicktime,video/webm,image/jpeg,image/png,image/webp" class="hidden" @change="pickFiles($event)">
        <p class="text-xs text-muted mt-2" x-show="cam.state==='idle' || cam.state==='error'">{{ __('Choisissez une ou plusieurs vidéos et photos : elles s\'enchaînent dans l\'ordre. 3 minutes au maximum.') }}@if($mode === 'duet') {{ __('La vidéo d\'origine commence en même temps que la vôtre.') }}@endif</p>
        <p x-show="adding" x-cloak class="text-sm mt-2 text-muted">{{ __('Préparation de vos fichiers…') }}</p>
        <p x-show="err" x-cloak x-text="err" class="text-sm mt-2" style="color:#dc2626"></p>
    </div>

    {{-- ÉTAPE : montage et publication --}}
    <form class="space-y-3" enctype="multipart/form-data" x-show="step==='edit'" x-cloak x-on:submit.prevent="submit($el)">
        <div class="card card-body">
            <div x-ref="stage" class="relative mx-auto bg-black rounded-lg overflow-hidden" :style="stageStyle()" @click="toggleStage()">
                @if($mode === 'duet')<video x-ref="prevOrig" src="{{ $original->video_url }}" playsinline preload="auto" :style="box('orig')"></video>@endif
                <video x-ref="prev" x-show="!isSeq" :src="apercu" playsinline preload="metadata" :style="prevStyle()"
                       @loadedmetadata="if (!isSeq) { vidAspect = $el.videoWidth / ($el.videoHeight || 1); trimInit($el); applyVolumes() }" @timeupdate="isSeq || onTick($el)" @play="isSeq || onPlay()" @pause="isSeq || onPause()" @ended="isSeq || onPause()"></video>
                {{-- Plusieurs vidéos et photos : le morceau en cours, entier, sur sa propre image floutée --}}
                <img x-show="isSeq && curClip && curClip.thumb" :src="curClip?.thumb || ''" alt="" :style="seqBackStyle()">
                <video x-ref="seqVid" x-show="isSeq && curClip?.type === 'video'" playsinline preload="auto" :style="seqStyle()" data-seq-video></video>
                <img x-show="isSeq && curClip?.type === 'image'" :src="curClip?.type === 'image' ? curClip.url : ''" alt="" :style="seqStyle()" data-seq-photo>
                <template x-for="o in overlays" :key="o.id">
                    <div x-show="ovShown(o)" :style="ovStyle(o)" @click.stop @pointerdown="ovDown($event, o)" @pointermove="ovMove($event, o)" @pointerup="ovUp($event)" @pointercancel="ovUp($event)" :class="o.text ? '' : 'opacity-60'"><span class="block" :class="o.pin || ''"><span :class="o.ploop || ''" :style="o.kind === 'bubble' ? 'display:flex;align-items:flex-start;gap:.55em' : 'display:block'"><img x-show="o.kind === 'bubble' && o.avatar && !o.avatarBad" :src="o.avatar" alt="" x-on:error="o.avatarBad = true" style="width:1.9em;height:1.9em;border-radius:9999px;object-fit:cover;flex:none"><span x-show="o.kind === 'bubble' && (!o.avatar || o.avatarBad)" x-text="o.initial" style="width:1.9em;height:1.9em;border-radius:9999px;background:#f97316;color:#fff;flex:none;display:flex;align-items:center;justify-content:center;font-weight:700"></span><span class="block min-w-0"><span x-show="o.kind === 'bubble'" x-text="o.label" class="block" style="font-size:.72em;font-weight:700;color:#6b7280"></span><span x-text="o.text || 'Votre texte'"></span></span></span></span></div>
                </template>
                <span x-show="!trim.playing && !sel" class="absolute inset-0 flex items-center justify-center pointer-events-none" style="z-index:3">
                    <span class="flex items-center justify-center rounded-full" style="width:3.6rem;height:3.6rem;background:rgba(0,0,0,.55);color:#fff"><x-icon name="play" class="w-7 h-7" /></span>
                </span>
            </div>
            <p class="text-sm font-semibold mt-3 -mb-1" x-show="isSeq && picked?.type === 'video'" x-cloak data-trim-title>{{ __('Découper la vidéo') }} <span x-text="pick + 1"></span></p>
            @include('partials.trim-bar')
            {{-- La suite : vidéos et photos dans l'ordre où elles passent --}}
            <div class="mt-3" data-sequence>
                <p class="text-sm font-semibold mb-1.5" x-show="isSeq" x-cloak>{{ __('Vos vidéos et photos') }} (<span x-text="clips.length"></span>)</p>
                <div class="flex gap-2 overflow-x-auto pb-1" x-show="isSeq" x-cloak>
                    <template x-for="(c, i) in clips" :key="c.id">
                        <button type="button" class="relative shrink-0 rounded-lg overflow-hidden bg-black" style="width:3.8rem;height:5.2rem" :style="{ outline: pick === i ? '3px solid #f97316' : 'none', outlineOffset: '-3px' }" @click="seqPause(); seqShow(i)" :aria-label="(i + 1) + ' / ' + clips.length" data-clip>
                            <img :src="c.thumb" alt="" class="w-full h-full object-cover">
                            <span class="absolute top-0.5 left-0.5 px-1.5 rounded bg-black/70 text-white text-xs font-bold" x-text="i + 1"></span>
                            <span class="absolute bottom-0.5 right-0.5 px-1 rounded bg-black/70 text-white" style="font-size:.65rem" x-text="(c.type === 'image' ? '🖼 ' : '') + trimFmt(clipLen(c))"></span>
                        </button>
                    </template>
                </div>
                <div class="mt-2 p-3 rounded-xl bg-surface space-y-2" x-show="isSeq && picked" x-cloak data-clip-tools>
                    <template x-if="picked && picked.type === 'image'">
                        <div><label class="input-label">{{ __('Temps à l\'écran :') }} <b x-text="clipLen(picked).toFixed(1).replace('.', ',') + ' s'"></b></label><input type="range" min="1" max="15" step="0.5" :value="picked.end" @input="photoSecs($event.target.value)" class="w-full" data-clip-secs></div>
                    </template>
                    <div class="flex gap-2 text-sm flex-wrap">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="pick === 0" @click="clipMove(pick, -1)" data-clip-before>{{ __('◀ Avancer') }}</button>
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="pick >= clips.length - 1" @click="clipMove(pick, 1)" data-clip-after>{{ __('Reculer ▶') }}</button>
                        <button type="button" class="btn btn-secondary btn-sm ml-auto" style="color:#dc2626" @click="clipRemove(pick)" data-clip-remove><x-icon name="trash" class="w-4 h-4" /> {{ __('Retirer') }}</button>
                    </div>
                </div>
                <div class="flex gap-2 mt-2 flex-wrap">
                    <button type="button" class="btn btn-primary btn-sm flex-1" :disabled="adding" @click="stopPreview(); $refs.file.click()" data-add-clips><x-icon name="upload" class="w-4 h-4" /> <span x-text="adding ? trad('Préparation…') : trad('Ajouter vidéos ou photos')">{{ __('Ajouter vidéos ou photos') }}</span></button>
                    <button type="button" class="btn btn-secondary btn-sm" x-show="recSupported" :disabled="adding" @click="recordMore()" data-record-more><x-icon name="camera" class="w-4 h-4" /> {{ __('Filmer la suite') }}</button>
                </div>
                <p class="text-xs mt-2" style="color:#b45309" x-show="musicLeft > 1 && finalSecs < 179" x-cloak data-music-left>{{ __('La musique continue encore') }} <b x-text="musicLeft"></b> {{ __('s après la fin : ajoutez des vidéos ou des photos pour en profiter.') }}</p>
                <div class="flex gap-2 mt-2 text-sm items-center" x-show="isSeq && !fixedCanvas" x-cloak data-seq-format>
                    <span class="text-xs text-muted">{{ __('Format') }}</span>
                    <button type="button" class="px-3 py-1 rounded-full border" :class="!isLand ? 'bg-primary text-white border-primary' : ''" @click="setOrient('portrait')">{{ __('Portrait') }}</button>
                    <button type="button" class="px-3 py-1 rounded-full border" :class="isLand ? 'bg-primary text-white border-primary' : ''" @click="setOrient('landscape')">{{ __('Paysage') }}</button>
                </div>
                <p x-show="err" x-cloak x-text="err" class="text-sm mt-2" style="color:#dc2626"></p>
            </div>
            <p class="text-xs text-muted mt-1">{{ __('Durée du reel :') }} <b x-text="trimFmt(finalSecs)"></b>@if($mode === 'stitch') (dont <span x-text="trimFmt(seg.end-seg.start)"></span> de l'original)@endif</p>

            {{-- Barre d'outils du studio : un clic mène à l'outil --}}
            <div class="mt-3 flex gap-2 overflow-x-auto pb-1" data-studio-tools role="toolbar" aria-label="{{ __('Outils du studio') }}">
                @php
                    $outils = [['studio-volume', 'volume', __('Volume')], ['studio-filter', 'palette', __('Filtres')], ['studio-voice', 'mic', __('Voix')], ['studio-speed', 'clock', __('Vitesse')], ['studio-text', 'text', __('Texte')], ['studio-quality', 'sliders', __('Qualité')]];
                @endphp
                @foreach($outils as [$id, $ic, $lb])
                <button type="button" class="shrink-0 flex flex-col items-center gap-1 px-3 py-2 rounded-xl bg-surface text-xs font-semibold hover:bg-hover transition" data-tool="{{ $id }}"
                        @click="document.getElementById('{{ $id }}')?.scrollIntoView({ behavior: 'smooth', block: 'center' }); stopPreview()">
                    <x-icon name="{{ $ic }}" class="w-5 h-5 text-primary" /> {{ $lb }}
                </button>
                @endforeach
            </div>

            {{-- Texte et autocollants posés sur la vidéo --}}
            <div class="mt-3 pt-3 border-t" style="border-color:var(--c-border)" data-overlays id="studio-text">
                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" class="btn btn-secondary text-sm" @click="addText()"><x-icon name="text" class="w-4 h-4" /> {{ __('Texte') }}</button>
                    <button type="button" class="btn btn-secondary text-sm" @click="stickersOpen = !stickersOpen; if (stickersOpen) { stopPreview(); ovDone(); }"><x-icon name="smile" class="w-4 h-4" /> {{ __('Autocollants') }}</button>
                    <span class="text-xs text-muted" x-show="overlays.length" x-text="overlays.length + ' élément(s) · touchez-en un pour le modifier'"></span>
                </div>
                @if($mode === 'stitch')<p class="text-xs text-muted mt-1">{{ __('En collage, les textes et autocollants apparaissent sur votre partie de la vidéo.') }}</p>@endif
                <div x-show="stickersOpen" x-cloak class="mt-2 p-2 rounded-xl bg-surface flex flex-wrap gap-1 overflow-y-auto" style="max-height:9rem">
                    <template x-for="e in stickers" :key="e"><button type="button" class="text-2xl leading-none p-1 rounded-lg hover:bg-black/10" @click="addSticker(e)" x-text="e"></button></template>
                </div>

                <template x-if="cur"><div class="mt-3 p-3 rounded-xl bg-surface space-y-3">
                    <template x-if="cur && cur.kind === 'text'">
                        <div class="space-y-3">
                            <textarea x-ref="ovText" x-model="cur.text" rows="2" maxlength="120" class="textarea w-full" placeholder="{{ __('Écrivez votre texte…') }}"></textarea>
                            <div class="flex gap-2 flex-wrap">
                                <template x-for="c in textColors" :key="c"><button type="button" class="rounded-full" :style="'width:1.7rem;height:1.7rem;background:'+c+';border:2px solid '+(cur.color===c ? 'var(--c-primary,#f97316)' : 'rgba(128,128,128,.5)')" :aria-label="'Couleur '+c" @click="cur.color=c"></button></template>
                            </div>
                            <div class="flex gap-2 overflow-x-auto pb-1" data-fonts>
                                <template x-for="f in fonts" :key="f[0]"><button type="button" class="px-3 py-1 rounded-full border whitespace-nowrap" :class="cur.font===f[0] ? 'bg-primary text-white border-primary' : ''" :style="'font-family:'+f[2]+';font-weight:'+f[3]+';font-size:1rem'" @click="cur.font=f[0]" x-text="f[1]"></button></template>
                            </div>
                            <div class="flex gap-2 text-sm">
                                <template x-for="[k,l] in [['outline','Contour'],['plain','Simple'],['box',trad('Fond')]]" :key="k"><button type="button" class="px-3 py-1 rounded-full border" :class="cur.style===k ? 'bg-primary text-white border-primary' : ''" @click="cur.style=k" x-text="l"></button></template>
                            </div>
                        </div>
                    </template>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div><label class="input-label">{{ __('Taille') }}</label><input type="range" :min="3" :max="cur && cur.kind === 'emoji' ? 60 : 30" step="0.5" x-model.number="cur.size" class="w-full"></div>
                        <div><label class="input-label">{{ __('Rotation :') }} <b x-text="(cur ? cur.rot : 0) + '°'"></b></label><input type="range" min="-180" max="180" step="5" x-model.number="cur.rot" class="w-full"></div>
                        <div><label class="input-label">{{ __('Apparaît à :') }} <b x-text="cur ? ovSecs(cur.a) : ''"></b></label><input type="range" min="0" max="100" step="1" :value="cur ? cur.a : 0" @input="ovTime('a', $event.target.value)" class="w-full"></div>
                        <div><label class="input-label">{{ __('Disparaît à :') }} <b x-text="cur ? ovSecs(cur.b) : ''"></b></label><input type="range" min="0" max="100" step="1" :value="cur ? cur.b : 100" @input="ovTime('b', $event.target.value)" class="w-full"></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" data-anims>
                        <div><label class="input-label">{{ __('Entrée') }}</label><select x-model="cur.animIn" class="input w-full" @change="previewAnim()"><template x-for="a in animsIn" :key="a[0]"><option :value="a[0]" x-text="a[1]" :selected="cur.animIn===a[0]"></option></template></select></div>
                        <div><label class="input-label">{{ __('Mouvement') }}</label><select x-model="cur.animLoop" class="input w-full" @change="previewAnim()"><template x-for="a in animsLoop" :key="a[0]"><option :value="a[0]" x-text="a[1]" :selected="cur.animLoop===a[0]"></option></template></select></div>
                        <div><label class="input-label">{{ __('Sortie') }}</label><select x-model="cur.animOut" class="input w-full"><option value="none">{{ __('Coupure nette') }}</option><option value="fade">{{ __('Fondu') }}</option></select></div>
                    </div>
                    <p class="text-xs text-muted" x-show="cur.animIn !== 'none' || cur.animLoop !== 'none'"><button type="button" class="text-primary font-semibold" @click="previewAnim()">{{ __('Voir l\'animation') }}</button> {{ __('· le rendu final est fait sur la vidéo publiée.') }}</p>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-secondary text-sm" style="color:#dc2626" @click="ovRemove()"><x-icon name="trash" class="w-4 h-4" /> {{ __('Supprimer') }}</button>
                        <button type="button" class="btn btn-primary text-sm flex-1" @click="ovDone()"><x-icon name="check" class="w-4 h-4" /> {{ __('OK') }}</button>
                    </div>
                </div></template>
            </div>
        </div>

        <div class="card card-body space-y-3">
            <p class="font-semibold">{{ __('Effets et son') }}</p>
            <div id="studio-filter">
                <div class="input-label">{{ __('Filtre') }}</div>
                <div class="flex gap-2 overflow-x-auto pb-1">
                    @foreach(['none' => 'Aucun', 'cinema' => 'Cinéma', 'dore' => 'Heure dorée', 'nuit' => 'Nuit', 'rose' => 'Rose', 'pastel' => 'Pastel', 'vintage' => 'Vintage', 'vhs' => 'VHS', 'glitch' => 'Glitch', 'chroma' => 'Aberration', 'glow' => 'Éclat doux', 'drama' => 'Intense', 'neon' => 'Néon', 'lissage' => 'Peau douce', 'vignette' => 'Vignette', 'contraste' => 'Contraste', 'contour' => 'Contour', 'negatif' => 'Négatif', 'noir' => 'Noir et blanc', 'sepia' => 'Sépia', 'chaud' => 'Chaud', 'froid' => 'Froid', 'vif' => 'Vif', 'fade' => 'Délavé'] as $k => $l)
                    <button type="button" class="px-3 py-1 rounded-full border text-sm whitespace-nowrap" :class="filter==='{{ $k }}' ? 'bg-primary text-white border-primary' : ''" @click="filter='{{ $k }}'">{{ $l }}</button>
                    @endforeach
                </div>
            </div>
            <div id="studio-speed">
                <div class="input-label">{{ __('Vitesse') }}</div>
                <div class="flex gap-2">
                    @foreach([[0.5, '0,5×'], [0.75, '0,75×'], [1, '1×'], [1.5, '1,5×'], [2, '2×']] as [$v, $l])
                    <button type="button" class="px-3 py-1 rounded-full border text-sm" :class="speed==={{ $v }} ? 'bg-primary text-white border-primary' : ''" @click="speed={{ $v }}">{{ $l }}</button>
                    @endforeach
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="mirror"> {{ __('Miroir (inverser gauche et droite)') }}</label>
            @if(! in_array($mode, ['duet', 'stitch'], true))
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="fadeIo"> {{ __('Fondu au début et à la fin') }}</label>
            <div id="studio-motion" data-motion>
                <div class="input-label">{{ __('Mouvement de l\'image') }}</div>
                <div class="flex gap-2 overflow-x-auto pb-1">
                    @foreach(['none' => 'Aucun', 'zoom_in' => 'Zoom avant', 'zoom_out' => 'Zoom arrière', 'pulse' => 'Pulsation', 'shake' => 'Tremblement', 'swing' => 'Balancier'] as $k => $l)
                    <button type="button" class="px-3 py-1 rounded-full border text-sm whitespace-nowrap" :class="motion==='{{ $k }}' ? 'bg-primary text-white border-primary' : ''" @click="motion='{{ $k }}'">{{ $l }}</button>
                    @endforeach
                </div>
                <p class="text-xs text-muted mt-1">{{ __('L\'aperçu bouge en boucle ; le mouvement est appliqué à la vidéo publiée.') }}</p>
            </div>
            @endif
            @if($mode === 'stitch')
            <div id="studio-transition" data-transition>
                <div class="input-label">{{ __('Transition entre l\'original et votre vidéo') }}</div>
                <div class="flex gap-2 overflow-x-auto pb-1">
                    @foreach(['none' => 'Coupure', 'fade' => 'Fondu', 'fadeblack' => 'Fondu noir', 'fadewhite' => 'Flash blanc', 'dissolve' => 'Dissolution', 'slideleft' => 'Glisse à gauche', 'slideright' => 'Glisse à droite', 'wipeleft' => 'Balayage', 'zoomin' => 'Zoom', 'circleopen' => 'Cercle', 'pixelize' => 'Pixels'] as $k => $l)
                    <button type="button" class="px-3 py-1 rounded-full border text-sm whitespace-nowrap" :class="transition==='{{ $k }}' ? 'bg-primary text-white border-primary' : ''" @click="transition='{{ $k }}'">{{ $l }}</button>
                    @endforeach
                </div>
            </div>
            @endif
            <div id="studio-voice" data-voice>
                <div class="input-label">{{ __('Effet de voix') }}</div>
                <div class="flex gap-2 overflow-x-auto pb-1">
                    @foreach(['none' => 'Naturelle', 'clair' => 'Voix nette', 'aigu' => 'Aiguë', 'grave' => 'Grave', 'echo' => 'Écho', 'stade' => 'Stade', 'radio' => 'Radio', 'robot' => 'Robot'] as $k => $l)
                    <button type="button" class="px-3 py-1 rounded-full border text-sm whitespace-nowrap" :class="voice==='{{ $k }}' ? 'bg-primary text-white border-primary' : ''" @click="voice='{{ $k }}'">{{ $l }}</button>
                    @endforeach
                </div>
                <p class="text-xs text-muted mt-1">{{ __('Appliqué à votre voix lors du montage (pas d\'aperçu avant la publication).') }}</p>
            </div>
            <div id="studio-quality">
                <div class="input-label">{{ __('Qualité de la vidéo') }}</div>
                <div class="flex gap-2 flex-wrap">
                    <template x-for="(q, k) in qualities" :key="k"><button type="button" class="px-3 py-1 rounded-full border text-sm" :class="quality===k ? 'bg-primary text-white border-primary' : ''" @click="setQuality(k)" x-text="q.label"></button></template>
                </div>
                <p class="text-xs text-muted mt-1">{{ __('La vidéo publiée est toujours allégée pour économiser l\'Internet de tous. HD : envoi plus rapide. Full HD : meilleure image de départ, mais plus de données à envoyer.') }}</p>
                <div class="input-label mt-3">{{ __('Qualité diffusée aux spectateurs') }}</div>
                <div class="flex gap-2 flex-wrap" data-video-quality>
                    @foreach(['eco' => [__('Économique'), '360p'], 'standard' => [__('Standard'), '480p'], 'hd' => [__('HD'), '720p'], 'fhd' => [__('Full HD'), '1080p']] as $cle => [$nom, $points])
                    <button type="button" class="px-3 py-1 rounded-full border text-sm" :class="videoQuality==='{{ $cle }}' ? 'bg-primary text-white border-primary' : ''" @click="videoQuality='{{ $cle }}'" data-quality-choice="{{ $cle }}">{{ $nom }} · {{ $points }}</button>
                    @endforeach
                </div>
                <p class="text-xs text-muted mt-1">{{ __('« Standard » est recommandé. Plus la qualité est haute, plus ceux qui regardent dépensent de données. Elle ne dépasse pas celle de la vidéo de départ.') }}</p>
            </div>
            @if(in_array($mode, ['duet', 'stitch'], true))
            <div data-orientation-edit>
                <div class="input-label">{{ __('Format de la vidéo finale') }}</div>
                <div class="flex gap-2 text-sm">
                    <button type="button" class="px-3 py-1 rounded-full border" :class="!isLand ? 'bg-primary text-white border-primary' : ''" @click="setOrient('portrait')">{{ __('Portrait') }}</button>
                    <button type="button" class="px-3 py-1 rounded-full border" :class="isLand ? 'bg-primary text-white border-primary' : ''" @click="setOrient('landscape')">{{ __('Paysage') }}</button>
                </div>
            </div>
            @endif
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 rounded-xl bg-surface" id="studio-volume">
                <p class="sm:col-span-2 text-sm font-semibold flex items-center gap-1.5"><x-icon name="volume" class="w-4 h-4" /> {{ __('Volume') }}</p>
                <div><label class="input-label">{{ __('Ma voix :') }} <b x-text="volOwn+' %'"></b></label><input type="range" min="0" max="200" step="10" x-model.number="volOwn" class="w-full"></div>
                @if($mode !== 'normal')
                <div><label class="input-label">{{ $mode === 'sound' ? 'La musique' : 'La vidéo d\'origine' }} : <b x-text="volOther+' %'"></b></label><input type="range" min="0" max="200" step="10" x-model.number="volOther" class="w-full" data-music-volume></div>
                @else
                <div x-show="isSound" x-cloak><label class="input-label">{{ __('La musique :') }} <b x-text="volOther+' %'"></b></label><input type="range" min="0" max="200" step="10" x-model.number="volOther" class="w-full" data-music-volume></div>
                @endif
            </div>
            @if($mode === 'sound' || ($mode === 'normal' && ! $remixOf && ! $reply))
            <div @if($mode === 'normal') x-show="isSound" x-cloak @endif data-music-start><label class="input-label">{{ __('Début de la musique :') }} <b x-text="trimFmt(soundStart)"></b></label><input type="range" min="0" :max="Math.max(0, cfg.soundDuration - 3)" step="1" x-model.number="soundStart" class="w-full"></div>
            @endif
            @if($mode === 'duet')
            <div>
                <div class="input-label">{{ __('Disposition') }}</div>
                <div class="flex gap-2 text-sm">
                    @foreach(['side' => 'Côte à côte', 'stack' => 'Haut / bas', 'pip' => 'Réaction'] as $k => $l)
                    <button type="button" class="px-3 py-1 rounded-full border" :class="layout==='{{ $k }}' ? 'bg-primary text-white border-primary' : ''" @click="layout='{{ $k }}'">{{ $l }}</button>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        <div class="card card-body space-y-3">
            <div><label class="input-label">{{ __('Légende') }}</label><textarea name="content" rows="3" maxlength="2000" class="textarea w-full" placeholder="Ajoutez une légende, des #hashtags, des @mentions…"></textarea></div>
            @if($mode === 'normal')
            <div class="grid grid-cols-2 gap-3">
                <div><label class="input-label">{{ __('Titre de la musique') }}</label><input name="audio_name" class="input w-full" maxlength="255"></div>
                <div><label class="input-label">{{ __('Artiste') }}</label><input name="audio_artist" class="input w-full" maxlength="255"></div>
            </div>
            @endif
            <div><label class="input-label">{{ __('Qui peut voir ce reel ?') }}</label>
                <select name="privacy" class="select w-full"><option value="public">{{ __('Tout le monde') }}</option><option value="friends">{{ __('Mes amis') }}</option><option value="only_me">{{ __('Moi uniquement') }}</option></select></div>
            <div class="space-y-1">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_remix" checked> {{ __('Autoriser les autres à créer à partir de ce reel') }}</label>
                <div class="pl-6 space-y-1">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_duet" @checked(auth()->user()->reel_allow_duet ?? true)> {{ __('Duo') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_stitch" @checked(auth()->user()->reel_allow_stitch ?? true)> {{ __('Collage') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_sound" @checked(auth()->user()->reel_allow_sound ?? true)> {{ __('Utiliser le son') }}</label>
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_download" checked> {{ __('Autoriser le téléchargement de la vidéo') }}</label>
            <p x-show="err" x-cloak x-text="err" class="text-sm" style="color:#dc2626"></p>
            <x-barre-envoi etat="barre" />
            <div class="flex gap-2">
                <button type="button" class="btn btn-secondary" :disabled="envoi" @click="redo()">{{ __('Refaire') }}</button>
                <button class="btn btn-primary flex-1" :disabled="envoi"><span x-text="envoi ? (sendPct < 100 ? 'Envoi… ' + sendPct + ' %' : 'Traitement…') : trad('Publier')">{{ __('Publier') }}</span></button>
            </div>
            @if($mode !== 'normal')<p class="text-xs text-muted">{{ __('Le montage (') }}{{ $mode === 'duet' ? 'duo' : ($mode === 'stitch' ? 'collage' : 'son') }}{{ __(') est assemblé sur nos serveurs : quelques secondes à quelques minutes, puis votre reel est publié et vous êtes prévenu.') }}</p>@endif
        </div>
    </form>
</div>
@endsection
