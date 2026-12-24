{{-- Informations propres au reel (musique, remix, duo, collage, son) sous la carte de publication --}}
@php
    $son = $reel->sound;
    if ($son && $son->visibility !== 'public' && (auth()->id() !== $son->user_id)) $son = null;   // son privé de l'auteur : pas de lien vers sa fiche
    $orig = $reel->originalReel;
    $monReel = auth()->id() === $reel->user_id;   // l'auteur peut toujours créer à partir de sa propre vidéo
    $peutDuo = $monReel || $reel->allowsDuet(); $peutCollage = $monReel || $reel->allowsStitch(); $peutSon = $son && ($monReel || $reel->allowsSound());
    $peutCreer = $peutDuo || $peutCollage || $peutSon || $reel->allow_remix;
    $autresSons = $son ? ($son->uses_count ?? 0) : 0;
@endphp
<div class="px-2 -mt-1 text-xs text-muted" x-data="{menu:false}" data-reel-meta>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
        <span><x-icon name="eye" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ number_format($reel->views_count) }} vue(s)</span>
        @if($reel->audio_name && ! $son)<span><x-icon name="music" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $reel->audio_name }}@if($reel->audio_artist) — {{ $reel->audio_artist }}@endif</span>@endif
        @if($reel->remix_type === 'reply')
            <span class="basis-full">
                <x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" />
                @if(isset($quotes[$reel->id]))
                    Réponse à <b>{{ $quotes[$reel->id]['name'] }}</b> : @if($quotes[$reel->id]['url'])<a href="{{ $quotes[$reel->id]['url'] }}" class="hover:underline italic">« {{ $quotes[$reel->id]['text'] }} »</a>@else<span class="italic">« {{ $quotes[$reel->id]['text'] }} »</span>@endif
                @elseif($reel->original_reel_id && $orig)
                    <a href="{{ route('reels.show', $orig) }}" class="hover:underline">Réponse à un commentaire sur le reel de {{ $orig->user->full_name }}</a>
                @else
                    Réponse à un commentaire
                @endif
            </span>
        @elseif($reel->original_reel_id && $orig)
            <a href="{{ route('reels.show', $orig) }}" class="hover:underline"><x-icon name="repeat" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" />
                @switch($reel->remix_type)
                    @case('duet') Duo avec {{ $orig->user->full_name }} @break
                    @case('stitch') Collage avec {{ $orig->user->full_name }} @break
                    @case('sound') Son de {{ $orig->user->full_name }} @break
                    @default Remix du reel de {{ $orig->user->full_name }}
                @endswitch
            </a>
        @endif
        @if($reel->remixes_count ?? 0)<a href="{{ route('reels.creations', $reel) }}" class="font-semibold text-primary hover:underline" data-creations-link><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $reel->remixes_count }} vidéo{{ $reel->remixes_count > 1 ? 's' : '' }} créée{{ $reel->remixes_count > 1 ? 's' : '' }} à partir de celle-ci</a>@endif
        @if(($reel->duets_count ?? 0) > 0)<a href="{{ route('reels.creations', [$reel, 'type' => 'duet']) }}" class="hover:underline">{{ $reel->duets_count }} duo{{ $reel->duets_count > 1 ? 's' : '' }}</a>@endif
        @if(($reel->replies_count ?? 0) > 0)<a href="{{ route('reels.creations', [$reel, 'type' => 'reply']) }}" class="hover:underline">{{ $reel->replies_count }} réponse{{ $reel->replies_count > 1 ? 's' : '' }} vidéo</a>@endif
        @if(($reel->stitches_count ?? 0) > 0)<a href="{{ route('reels.creations', [$reel, 'type' => 'stitch']) }}" class="hover:underline">{{ $reel->stitches_count }} collage{{ $reel->stitches_count > 1 ? 's' : '' }}</a>@endif
        @if($autresSons > 0 && $son)<a href="{{ route('sounds.show', $son) }}" class="hover:underline">{{ $autresSons }} vidéo{{ $autresSons > 1 ? 's' : '' }} avec ce son</a>@endif

        {{-- Créer à partir de ce reel : duo, collage, utiliser ce son --}}
        @if($peutCreer)
        <div class="relative ml-auto">
            <button type="button" class="w-9 h-9 rounded-full bg-primary/10 text-primary flex items-center justify-center hover:bg-primary/20 transition" data-create-from-reel @click="menu=!menu" @keydown.escape.window="menu=false" aria-haspopup="true" :aria-expanded="menu" title="{{ __('Créer avec ce reel') }}" aria-label="{{ __('Créer avec ce reel : duo, collage, son') }}">
                <x-icon name="swoosh" class="w-5 h-5" />
            </button>
            <div x-show="menu" x-cloak @click.outside="menu=false" class="absolute right-0 bottom-full mb-1 z-20 w-60 rounded-xl shadow-lg border bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-gray-100 overflow-hidden" role="menu">
                @if($peutDuo)<a role="menuitem" style="color:inherit" href="{{ route('reels.create', ['mode' => 'duet', 'of' => $reel->id]) }}" class="block px-4 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-700"><b>{{ __('Duo') }}</b><br><span class="text-xs text-muted">{{ __('Votre vidéo à côté de celle-ci') }}</span></a>@endif
                @if($peutCollage)<a role="menuitem" style="color:inherit" href="{{ route('reels.create', ['mode' => 'stitch', 'of' => $reel->id]) }}" class="block px-4 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-700"><b>{{ __('Collage') }}</b><br><span class="text-xs text-muted">{{ __('Un extrait de celle-ci, puis la vôtre') }}</span></a>@endif
                @if($peutSon)<a role="menuitem" style="color:inherit" href="{{ route('reels.create', ['mode' => 'sound', 'sound' => $son->id]) }}" class="block px-4 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-700"><b>{{ __('Utiliser ce son') }}</b><br><span class="text-xs text-muted">{{ __('Filmez avec cette musique') }}</span></a>@endif
                @if($monReel || $reel->allow_remix)<a role="menuitem" style="color:inherit" href="{{ route('reels.create', ['remix' => $reel->id]) }}" class="block px-4 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-700"><b>{{ __('Remixer') }}</b><br><span class="text-xs text-muted">{{ __('Votre vidéo, créditée à l\'auteur') }}</span></a>@endif
            </div>
        </div>
        @endif
    </div>

    {{-- Disque du son : photo de profil qui tourne, comme sur TikTok ; mène à la page du son --}}
    <div class="flex items-center gap-2 mt-2">
        @if($son)
        <a href="{{ route('sounds.show', $son) }}" class="flex items-center gap-2 min-w-0 hover:underline" title="{{ __('Voir les vidéos avec ce son') }}">
            <span class="shrink-0 rounded-full overflow-hidden border-2 border-gray-300 dark:border-gray-600 animate-spin" style="width:2.2rem;height:2.2rem;animation-duration:6s;background:#111"><img src="{{ $reel->user->avatar_url }}" alt="" class="w-full h-full object-cover" loading="lazy"></span>
            <span class="truncate"><x-icon name="music" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $son->title }} — {{ $son->artist ?: $son->user->full_name }}</span>
        </a>
        @endif
    </div>

    @if($reel->user_id === auth()->id())
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mt-2" x-data="{f: @js($reel->only(['allow_remix', 'allow_duet', 'allow_stitch', 'allow_sound'])), dl: @js((bool) $reel->post?->allow_download),
         set(k) { act('{{ route('reels.update', $reel) }}', 'PUT', {[k]: this.f[k]}).catch(() => this.f[k] = !this.f[k]); }}">
        <label class="flex items-center gap-1 cursor-pointer"><input type="checkbox" x-model="f.allow_remix" x-on:change="set('allow_remix')"> {{ __('Autoriser les remix') }}</label>
        <template x-if="f.allow_remix">
            <span class="flex flex-wrap items-center gap-x-4">
                <label class="flex items-center gap-1 cursor-pointer"><input type="checkbox" x-model="f.allow_duet" x-on:change="set('allow_duet')"> {{ __('Duo') }}</label>
                <label class="flex items-center gap-1 cursor-pointer"><input type="checkbox" x-model="f.allow_stitch" x-on:change="set('allow_stitch')"> {{ __('Collage') }}</label>
                <label class="flex items-center gap-1 cursor-pointer"><input type="checkbox" x-model="f.allow_sound" x-on:change="set('allow_sound')"> {{ __('Son') }}</label>
            </span>
        </template>
        <label class="flex items-center gap-1 cursor-pointer ml-auto"><input type="checkbox" x-model="dl" x-on:change="act('/posts/{{ $reel->post_id }}','PUT',{allow_download:dl}).catch(()=>dl=!dl)"> {{ __('Autoriser le téléchargement') }}</label>
    </div>
    @endif
</div>
