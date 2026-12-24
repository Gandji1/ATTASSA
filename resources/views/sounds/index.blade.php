@extends('layouts.app')
@section('title', 'Découvrir les sons')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6"
     x-data="{ cur: null, toggle(id) { const a = this.$refs['a' + id]; if (!a) return; if (!a.paused) { a.pause(); return; }
        document.querySelectorAll('audio,video').forEach(m => { if (m !== a) m.pause(); }); a.play().catch(() => {}); },
        async fav(url) { try { const d = await act(url); toast(d.favorite ? 'Son ajouté aux favoris' : 'Son retiré des favoris'); return d.favorite; } catch (e) { return null; } } }">
    <a href="{{ route('reels.index') }}" class="text-sm text-primary">{{ __('← Reels') }}</a>
    <div class="flex items-center justify-between gap-3 mt-2 mb-4">
        <h1 class="text-2xl font-bold">{{ $tab === 'mine' ? 'Mes sons' : 'Découvrir les sons' }}</h1>
        <a href="{{ route('reels.create') }}" class="btn btn-primary text-sm">{{ __('+ Créer un reel') }}</a>
    </div>

    <div class="tab-nav mb-3" style="overflow-x:auto;white-space:nowrap">
        @foreach(['trend' => 'Tendance', 'new' => 'Nouveautés', 'library' => 'Bibliothèque', 'fav' => 'Favoris', 'mine' => 'Mes sons'] as $k => $l)
        <a href="{{ route('sounds.index', array_filter(['tab' => $k === 'trend' ? null : $k, 'q' => $q ?: null, 'cat' => $cat])) }}" class="tab-item {{ $tab === $k ? 'active' : '' }}">{{ __($l) }}</a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('sounds.index') }}" class="mb-3 flex gap-2">
        <input type="hidden" name="tab" value="{{ $tab }}">
        @if($cat)<input type="hidden" name="cat" value="{{ $cat }}">@endif
        <input type="search" name="q" value="{{ $q }}" maxlength="60" class="input w-full" placeholder="{{ __('Rechercher un son ou un artiste…') }}">
        <button class="btn btn-secondary" aria-label="{{ __('Rechercher') }}"><x-icon name="search" class="w-4 h-4" /></button>
    </form>

    <div class="flex gap-2 mb-4" style="overflow-x:auto;white-space:nowrap;padding-bottom:.25rem" data-cats>
        <a href="{{ route('sounds.index', array_filter(['tab' => $tab === 'trend' ? null : $tab, 'q' => $q ?: null])) }}" class="chip {{ ! $cat ? 'chip-active' : '' }}" style="padding:.3rem .8rem;border-radius:999px;font-size:.8rem;{{ ! $cat ? 'background:var(--c-primary,#f97316);color:#fff' : 'background:rgba(127,127,127,.15)' }}">{{ __('Tout') }}</a>
        @foreach(\App\Models\Sound::CATEGORIES as $ck => $cl)
        <a href="{{ route('sounds.index', array_filter(['tab' => $tab === 'trend' ? null : $tab, 'q' => $q ?: null, 'cat' => $ck])) }}" style="padding:.3rem .8rem;border-radius:999px;font-size:.8rem;{{ $cat === $ck ? 'background:var(--c-primary,#f97316);color:#fff' : 'background:rgba(127,127,127,.15);color:inherit' }}">{{ $cl }}</a>
        @endforeach
    </div>

    @if($tab === 'mine')
    <div class="card card-body mb-4" x-data="soundAdd({ open: {{ request()->boolean('add') ? 'true' : 'false' }}, url: '{{ route('sounds.store') }}', mine: '{{ route('sounds.index', ['tab' => 'mine']) }}' })">
        <button type="button" class="flex items-center gap-3 w-full text-left" @click="open = !open" :aria-expanded="open">
            <span class="shrink-0 flex items-center justify-center rounded-full text-white" style="width:2.6rem;height:2.6rem;background:var(--c-primary,#f97316)"><x-icon name="plus" class="w-5 h-5" /></span>
            <span class="flex-1"><b class="block">{{ __('Ajouter un son') }}</b><span class="text-sm text-muted">{{ __('Un fichier audio ou une vidéo, ou enregistrez-vous : tous les formats sont acceptés.') }}</span></span>
        </button>
        <div x-show="open" x-cloak class="mt-4 space-y-3" data-add-panel>
            <div class="tab-nav">
                <button type="button" class="tab-item" :class="mode === 'file' && 'active'" @click="mode = 'file'">{{ __('Depuis un fichier') }}</button>
                <button type="button" class="tab-item" :class="mode === 'record' && 'active'" @click="mode = 'record'">{{ __('M\'enregistrer') }}</button>
            </div>
            <div x-show="mode === 'file'">
                <label class="input-label">{{ __('Fichier audio ou vidéo') }}</label>
                <input type="file" name="file" accept="audio/*,video/*,.mp3,.wav,.m4a,.aac,.ogg,.oga,.opus,.flac,.wma,.amr,.aif,.aiff,.mka,.mp4,.m4v,.mov,.mkv,.webm,.avi,.3gp,.flv,.wmv,.mpg,.mpeg,.ts" class="input w-full" @change="pick($event)">
                <p class="text-xs text-muted mt-1">{{ __('MP3, WAV, M4A, AAC, OGG, OPUS, FLAC, WMA, AMR… et les vidéos MP4, MOV, MKV, WEBM, AVI, 3GP… (le son de la vidéo est extrait). 300 Mo au plus, 10 minutes gardées.') }}</p>
            </div>
            <div x-show="mode === 'record'" class="text-center space-y-2">
                <div class="text-3xl font-bold tabular-nums" x-text="fmt(recSecs)"></div>
                <p class="text-xs text-muted" x-show="!rec && !recUrl">{{ __('Parlez, chantez ou captez un son : 5 minutes au maximum.') }}</p>
                <p class="text-sm" style="color:#dc2626" x-show="recErr" x-text="recErr"></p>
                <div class="flex justify-center gap-2">
                    <button type="button" class="btn btn-primary" x-show="!rec && !recUrl" @click="startRec()"><x-icon name="mic" class="w-4 h-4" /> {{ __('Démarrer') }}</button>
                    <button type="button" class="btn btn-primary" x-show="rec" x-cloak @click="stopRec()" style="background:#dc2626">{{ __('Arrêter') }}</button>
                    <button type="button" class="btn btn-secondary" x-show="recUrl" x-cloak @click="resetRec()">{{ __('Refaire') }}</button>
                </div>
                <audio x-show="recUrl" x-cloak :src="recUrl" controls class="w-full"></audio>
            </div>
            <div x-show="ready" x-cloak class="space-y-3">
                <div><label class="input-label">{{ __('Titre') }}</label><input type="text" name="title" x-model="title" maxlength="80" class="input w-full" placeholder="{{ __('Nom du son') }}"></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="input-label">{{ __('Artiste (facultatif)') }}</label><input type="text" x-model="artist" maxlength="80" class="input w-full"></div>
                    <div><label class="input-label">{{ __('Catégorie') }}</label>
                        <select x-model="category" class="input w-full"><option value="">—</option>@foreach(\App\Models\Sound::CATEGORIES as $ck => $cl)<option value="{{ $ck }}">{{ $cl }}</option>@endforeach</select></div>
                </div>
                <div x-show="mode === 'file'"><label class="input-label">{{ __('Commencer à :') }} <b x-text="fmt(start)"></b> <span class="text-muted font-normal">{{ __('(pour ignorer le début du fichier)') }}</span></label><input type="range" min="0" max="600" step="1" x-model.number="start" class="w-full"></div>
                <div><label class="input-label">{{ __('Qui peut utiliser ce son ?') }}</label>
                    <select x-model="visibility" class="input w-full"><option value="private">{{ __('Moi seul(e) (privé)') }}</option><option value="public">{{ __('Tout le monde (public)') }}</option></select></div>
                <label class="flex items-start gap-2 text-sm" x-show="visibility === 'public'" x-cloak><input type="checkbox" x-model="rights" class="mt-1"> <span>{{ __('Je confirme avoir le droit de partager ce son (c\'est ma création ou un son libre de droits).') }}</span></label>
            </div>
            <p class="text-sm" style="color:#dc2626" x-show="err" x-text="err"></p>
            <div x-show="busy" x-cloak class="text-sm text-muted">{{ __('Envoi…') }} <b x-text="pct + ' %'"></b></div>
            <button type="button" class="btn btn-primary w-full" x-show="ready" x-cloak :disabled="busy" @click="submit()">{{ __('Ajouter à mes sons') }}</button>
        </div>
    </div>
    @if($processing)<p class="text-sm text-muted mb-3">{{ __('Vos sons en cours de traitement apparaîtront ici dans un instant.') }}</p>@endif
    @endif

    @forelse($sounds as $s)
    @if($tab === 'mine')
    <div class="card card-body mb-3" data-sound="{{ $s->id }}" x-show="!gone"
         x-data="soundRow({ status: '{{ $s->status }}', error: @js($s->error), title: @js($s->title), visibility: '{{ $s->visibility }}', audioUrl: @js($s->audio_url), duration: {{ (int) $s->duration }},
                            statusUrl: '{{ route('sounds.status', $s) }}', url: '{{ route('sounds.update', $s) }}' })">
        <div class="flex items-center gap-3">
            <button type="button" class="shrink-0 relative rounded-full overflow-hidden" style="width:3.6rem;height:3.6rem;background:#111" :disabled="status !== 'ready'" @click="toggle({{ $s->id }})" aria-label="Écouter {{ $s->title }}">
                <img src="{{ $s->sourceReel?->thumbnail_url ?: $s->user->avatar_url }}" alt="" class="w-full h-full object-cover" loading="lazy">
                <span class="absolute inset-0 flex items-center justify-center text-white" style="background:rgba(0,0,0,.45)">
                    <span x-show="status === 'ready' && cur !== {{ $s->id }}"><x-icon name="play" class="w-5 h-5" /></span>
                    <span x-show="status === 'ready' && cur === {{ $s->id }}" x-cloak><x-icon name="pause" class="w-5 h-5" /></span>
                    <span x-show="status === 'processing'" x-cloak class="text-[10px] font-semibold">…</span>
                    <span x-show="status === 'failed'" x-cloak><x-icon name="x" class="w-5 h-5" /></span>
                </span>
            </button>
            <audio x-ref="a{{ $s->id }}" :src="status === 'ready' ? audioUrl : ''" preload="none" @play="cur = {{ $s->id }}" @pause="if (cur === {{ $s->id }}) cur = null" @ended="if (cur === {{ $s->id }}) cur = null"></audio>
            <div class="min-w-0 flex-1">
                <template x-if="!edit">
                    <a href="{{ route('sounds.show', $s) }}" class="block font-semibold truncate" style="color:inherit" x-text="title"></a>
                </template>
                <template x-if="edit"><input type="text" x-model="draft" maxlength="80" class="input w-full text-sm" @keydown.enter.prevent="rename()" @keydown.escape="edit = false"></template>
                <span class="block text-sm text-muted truncate">{{ $s->artist ?: \App\Models\Sound::ORIGINS[$s->origin] ?? '' }}{{ $s->category_label ? ' · '.$s->category_label : '' }}</span>
                <span class="block text-xs text-muted" x-show="status === 'ready'">{{ $s->uses_count }} vidéo{{ $s->uses_count > 1 ? 's' : '' }}{{ $s->duration ? ' · '.floor($s->duration / 60).':'.str_pad($s->duration % 60, 2, '0', STR_PAD_LEFT) : '' }} · <span x-text="visibility === 'public' ? trad('Public') : 'Privé'"></span></span>
                <span class="block text-xs" style="color:#d97706" x-show="status === 'processing'" x-cloak>{{ __('Traitement en cours…') }}</span>
                <span class="block text-xs" style="color:#dc2626" x-show="status === 'failed'" x-cloak x-text="error || 'Ce son n\'a pas pu être traité.'"></span>
            </div>
            <a x-show="status === 'ready'" href="{{ route('reels.create', ['mode' => 'sound', 'sound' => $s->id]) }}" class="btn btn-primary text-sm shrink-0">{{ __('Utiliser') }}</a>
        </div>
        @if(! in_array($s->origin, ['reel', 'library'], true))
        <div class="flex flex-wrap gap-3 mt-2 text-xs pt-2" style="border-top:1px solid rgba(127,127,127,.2)">
            <button type="button" class="text-primary" x-show="status === 'ready' && !edit" @click="draft = title; edit = true">{{ __('Renommer') }}</button>
            <button type="button" class="text-primary" x-show="edit" x-cloak @click="rename()">{{ __('Enregistrer') }}</button>
            <button type="button" class="text-primary" x-show="status === 'ready'" @click="toggleVis()" x-text="visibility === 'public' ? 'Rendre privé' : trad('Partager')"></button>
            <button type="button" style="color:#dc2626" @click="remove()">{{ __('Supprimer') }}</button>
        </div>
        @endif
    </div>
    @else
    <div class="card card-body mb-3 flex items-center gap-3" data-sound="{{ $s->id }}">
        <button type="button" class="shrink-0 relative rounded-full overflow-hidden" style="width:3.6rem;height:3.6rem;background:#111" @click="toggle({{ $s->id }})" aria-label="Écouter {{ $s->title }}">
            <img src="{{ $s->sourceReel?->thumbnail_url ?: $s->user->avatar_url }}" alt="" class="w-full h-full object-cover" loading="lazy">
            <span class="absolute inset-0 flex items-center justify-center text-white" style="background:rgba(0,0,0,.35)">
                <span x-show="cur !== {{ $s->id }}"><x-icon name="play" class="w-5 h-5" /></span>
                <span x-show="cur === {{ $s->id }}" x-cloak><x-icon name="pause" class="w-5 h-5" /></span>
            </span>
        </button>
        <audio x-ref="a{{ $s->id }}" src="{{ $s->audio_url }}" preload="none" @play="cur = {{ $s->id }}" @pause="if (cur === {{ $s->id }}) cur = null" @ended="if (cur === {{ $s->id }}) cur = null"></audio>
        <a href="{{ route('sounds.show', $s) }}" class="min-w-0 flex-1" style="color:inherit">
            <span class="block font-semibold truncate">{{ $s->title }}</span>
            <span class="block text-sm text-muted truncate">{{ $s->artist ?: $s->user->full_name }}{{ $s->category_label ? ' · '.$s->category_label : '' }}</span>
            <span class="block text-xs text-muted">{{ $s->uses_count }} vidéo{{ $s->uses_count > 1 ? 's' : '' }}@if($s->week_count) · {{ $s->week_count }} cette semaine @endif{{ $s->duration ? ' · '.floor($s->duration / 60).':'.str_pad($s->duration % 60, 2, '0', STR_PAD_LEFT) : '' }}</span>
        </a>
        <button type="button" class="shrink-0 p-2 rounded-full" style="color:#f59e0b" x-data="{ on: {{ $s->is_fav ? 'true' : 'false' }} }" :aria-pressed="on" aria-label="{{ __('Favori') }}"
                @click="fav('/sounds/{{ $s->id }}/favorite').then(v => { if (v !== null) on = v })">
            <span x-show="!on"><x-icon name="star" class="w-5 h-5" /></span><span x-show="on" x-cloak><x-icon name="star-fill" class="w-5 h-5" /></span>
        </button>
        <a href="{{ route('reels.create', ['mode' => 'sound', 'sound' => $s->id]) }}" class="btn btn-primary text-sm shrink-0">{{ __('Utiliser') }}</a>
    </div>
    @endif
    @empty
    <div class="card card-body text-center py-12">
        <div class="mb-3"><x-icon name="music" class="inline-block w-10 h-10 text-muted" /></div>
        <p class="font-semibold">
            @if($q !== '') Aucun son ne correspond à « {{ $q }} ».
            @elseif($tab === 'mine') Vous n'avez pas encore de son à vous.
            @elseif($tab === 'library') La bibliothèque Attasa est vide pour le moment.
            @elseif($tab === 'fav') Vous n'avez pas encore de son favori.
            @else Aucun son disponible pour l'instant. @endif
        </p>
        <p class="text-sm text-muted mt-1">
            @if($tab === 'mine') Importez un fichier audio ou une vidéo, ou enregistrez-vous : vos sons restent privés tant que vous ne les partagez pas.
            @elseif($tab === 'fav') Touchez l'étoile d'un son pour le retrouver ici.
            @else Chaque reel publié donne un son que les autres peuvent utiliser. @endif
        </p>
    </div>
    @endforelse

    <div class="mt-4">{{ $sounds->links() }}</div>
</div>
@endsection
