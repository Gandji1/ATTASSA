{{-- Informations propres au reel (musique, remix) sous la carte de publication --}}
<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted px-2 -mt-1">
    <span><x-icon name="eye" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ number_format($reel->views_count) }} vue(s)</span>
    @if($reel->audio_name)<span><x-icon name="music" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $reel->audio_name }}@if($reel->audio_artist) — {{ $reel->audio_artist }}@endif</span>@endif
    @if($reel->original_reel_id && $reel->originalReel)
        <a href="{{ route('reels.show', $reel->originalReel) }}" class="hover:underline"><x-icon name="repeat" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Remix du reel de {{ $reel->originalReel->user->full_name }}</a>
    @endif
    @if($reel->remixes_count ?? 0)<a href="{{ route('reels.show', $reel) }}" class="hover:underline">{{ $reel->remixes_count }} remix</a>@endif
    @if($reel->allow_remix)
        <a href="{{ route('reels.create', ['remix' => $reel->id]) }}" class="text-primary font-semibold hover:underline"><x-icon name="repeat" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Remixer</a>
    @endif
    @if($reel->user_id === auth()->id())
        <label class="flex items-center gap-1 cursor-pointer ml-auto" x-data="{dl: @js((bool) $reel->post?->allow_download)}">
            <input type="checkbox" x-model="dl" x-on:change="act('/posts/{{ $reel->post_id }}','PUT',{allow_download:dl}).catch(()=>dl=!dl)"> Autoriser le téléchargement
        </label>
        <label class="flex items-center gap-1 cursor-pointer" x-data="{on: @js((bool) $reel->allow_remix)}">
            <input type="checkbox" x-model="on" x-on:change="act('{{ route('reels.update', $reel) }}','PUT',{allow_remix:on}).catch(()=>on=!on)"> Autoriser les remix
        </label>
    @endif
</div>
