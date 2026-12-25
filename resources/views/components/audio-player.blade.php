{{-- Lecteur audio de publication, grand format : pochette pleine largeur, icône lecture au centre, barre de progression visible seulement une fois la lecture lancée.
     <x-audio-player :src="$url" :cover="$thumb" :title="..." :post-id="..."/> --}}
@props(['src', 'cover' => null, 'title' => 'Audio', 'postId' => null, 'download' => true])
<div x-data="audioPlayer()" class="audio-player relative w-full overflow-hidden select-none" style="aspect-ratio:16/9;max-height:34rem;background:linear-gradient(135deg,var(--c-primary,#F97316),#8B5CF6)"
     @if($postId) data-post-audio="{{ $postId }}" @endif @unless($download) oncontextmenu="return false" @endunless>
    @if($cover)
    <img src="{{ $cover }}" alt="" class="absolute inset-0 w-full h-full object-cover" loading="lazy">
    @else
    <div class="absolute inset-0 flex items-center justify-center text-white/30"><x-icon name="music" class="w-32 h-32" :stroke="1.2" /></div>
    @endif
    {{-- Voile pour la lisibilité --}}
    <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/5 to-black/20 pointer-events-none"></div>

    {{-- Toucher n'importe où : lecture / pause --}}
    <button type="button" @click="toggle()" class="absolute inset-0 w-full h-full flex items-center justify-center focus:outline-none" :aria-label="playing ? trad('Pause') : 'Lecture'">
        <span class="w-20 h-20 rounded-full bg-white/90 text-black flex items-center justify-center shadow-xl transition-all duration-300"
              :class="playing ? 'opacity-0 scale-90 hover:opacity-90' : 'opacity-100 hover:scale-105'">
            <span x-show="!playing" class="ml-1"><x-icon name="play" class="w-9 h-9" /></span>
            <span x-show="playing" x-cloak><x-icon name="pause" class="w-9 h-9" /></span>
        </span>
    </button>

    {{-- Titre --}}
    <div class="absolute left-4 right-4 top-3 text-white text-sm font-semibold truncate drop-shadow pointer-events-none flex items-center gap-2">
        <x-icon name="music" class="w-4 h-4 flex-shrink-0" /> <span class="truncate">{{ $title }}</span>
    </div>

    {{-- Barre de progression : seulement après le premier lancement --}}
    <div x-show="started" x-cloak x-transition.opacity class="absolute left-0 right-0 bottom-0 px-4 pb-3 pt-6 text-white bg-gradient-to-t from-black/70 to-transparent">
        <input type="range" min="0" max="100" step="0.1" :value="pct" @input="seek($event.target.value)" class="w-full h-1.5 accent-primary cursor-pointer" aria-label="{{ __('Position') }}">
        <div class="flex justify-between text-xs tabular-nums mt-1"><span x-text="fmt(current)">0:00</span><span x-text="fmt(duration)">0:00</span></div>
    </div>

    <audio x-ref="a" @if($postId) data-watch-post="{{ $postId }}" @endif src="{{ $src }}" preload="metadata" class="hidden" @unless($download) controlsList="nodownload noremoteplayback" @endunless
           @if($postId) x-on:play.once="fetch('/posts/{{ $postId }}/view',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}}).catch(()=>{})" @endif></audio>
</div>
