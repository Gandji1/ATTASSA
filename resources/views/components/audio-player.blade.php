{{-- Lecteur audio de publication : pochette, lecture/pause, barre de progression, durée. <x-audio-player :src="$url" :cover="$thumb" :title="..." :post-id="..."/> --}}
@props(['src', 'cover' => null, 'title' => 'Audio', 'postId' => null])
<div x-data="audioPlayer()" class="audio-player flex items-center gap-3 p-3 rounded-xl border mx-3 my-2" style="background:var(--c-surface,transparent);border-color:var(--c-border)"
     @if($postId) data-post-audio="{{ $postId }}" @endif>
    <div class="relative w-16 h-16 rounded-xl overflow-hidden flex-shrink-0 flex items-center justify-center text-white"
         style="background:linear-gradient(135deg,var(--c-primary,#F97316),#8B5CF6)">
        @if($cover)
        <img src="{{ $cover }}" alt="" class="absolute inset-0 w-full h-full object-cover" loading="lazy">
        @else
        <x-icon name="music" class="w-7 h-7" />
        @endif
    </div>
    <div class="flex-1 min-w-0">
        <p class="text-sm font-semibold truncate">{{ $title }}</p>
        <div class="flex items-center gap-2 mt-1.5">
            <button type="button" @click="toggle()" class="w-9 h-9 rounded-full bg-primary text-white flex items-center justify-center flex-shrink-0 hover:opacity-90 transition"
                    :aria-label="playing ? 'Pause' : 'Lecture'">
                <span x-show="!playing"><x-icon name="play" class="w-4 h-4" /></span>
                <span x-show="playing" x-cloak><x-icon name="pause" class="w-4 h-4" /></span>
            </button>
            <input type="range" min="0" max="100" step="0.1" :value="pct" @input="seek($event.target.value)" class="flex-1 h-1.5 accent-primary cursor-pointer" aria-label="Position">
            <span class="text-xs text-muted tabular-nums w-20 text-right" x-text="fmt(current) + ' / ' + fmt(duration)">0:00 / 0:00</span>
        </div>
    </div>
    <audio x-ref="a" src="{{ $src }}" preload="metadata" class="hidden"
           @if($postId) x-on:play.once="fetch('/posts/{{ $postId }}/view',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}}).catch(()=>{})" @endif></audio>
</div>
