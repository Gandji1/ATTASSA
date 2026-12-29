{{-- Photos, vidéos et sons d'une publication. Le même rendu sert à la carte et à la publication republiée. --}}
@props(['media', 'postId', 'allowDl' => true, 'estAdulte' => false, 'source' => null, 'va' => null])
@php
    $mediaArr = $media;
    $mCount = count($mediaArr);
    $premiereVideo = collect($mediaArr)->search(fn ($m) => (data_get($m, 'type') ?? '') === 'video');
@endphp
    <div @if($estAdulte) x-data="{ voile: true }" @endif>
    @if($estAdulte)
    <div x-show="voile" class="adulte-voile" x-on:click="voile = false" role="button" tabindex="0"
         x-on:keydown.enter="voile = false">
        <x-icon name="eye-off" class="w-8 h-8" />
        <b class="mt-2">{{ __('Contenu réservé aux adultes') }}</b>
        <span class="text-xs mt-1 opacity-80">{{ __('Touchez pour afficher') }}</span>
    </div>
    @endif
    <div @if($estAdulte) x-show="! voile" x-cloak @endif class="post-media {{ $mCount === 1 ? 'photo-grid-1' : ($mCount === 2 ? 'photo-grid-2' : ($mCount === 3 ? 'photo-grid-3' : 'photo-grid-n')) }}"
         data-count="+{{ max(0,$mCount-4) }}">
        @foreach(array_slice($mediaArr, 0, $mCount > 4 ? 4 : $mCount) as $i => $media)
        @php
            $isVideo  = ($media['type'] ?? $media->type ?? '') === 'video';
            $isAudio  = ($media['type'] ?? $media->type ?? '') === 'audio';
            $url      = $media['url'] ?? $media->url ?? asset('images/placeholder.svg');
            $thumb    = $media['thumbnail_url'] ?? $media->thumbnail_url ?? $url;
            // Photo : on sert la taille de l'écran, pas l'original (et la petite vignette en mode économie).
            $affiche  = $media['affichage_url'] ?? $media->affichage_url ?? $url;
            if (auth()->check() && auth()->user()->data_saver) { $affiche = $thumb; }
        @endphp
        <div class="{{ $mCount === 1 || $isAudio ? '' : 'aspect-1-1' }} overflow-hidden {{ $mCount > 1 ? 'rounded-lg' : '' }} relative">
            @if($isAudio)
            <x-audio-player :src="$url" :cover="($media['thumbnail_url'] ?? $media->thumbnail_url ?? null)" :title="\Illuminate\Support\Str::limit(pathinfo((string) ($media['original_name'] ?? $media->original_name ?? 'Audio'), PATHINFO_FILENAME) ?: 'Audio', 60)" :post-id="$postId" :download="$allowDl" />
            @elseif($isVideo)
            {{-- Lecteur natif ; la vue n'est comptée qu'à la première lecture (une par membre et par jour, côté serveur) --}}
            @php
                // Proportions réelles de la vidéo (si connues) : un portrait occupe une fenêtre portrait, un paysage reste en 16:9, sans bandes inutiles
                $vw = (int) ($media['width'] ?? $media->width ?? 0); $vh = (int) ($media['height'] ?? $media->height ?? 0);
                $vr = $vw > 0 && $vh > 0 ? max(0.5, min(2.4, $vw / $vh)) : 16 / 9;
                $vStyle = 'max-height:34rem;aspect-ratio:'.number_format($vr, 4, '.', '').';object-fit:contain;'.($vr < 1 ? 'width:min(100%,'.number_format(34 * $vr, 2, '.', '').'rem);margin:0 auto;display:block;' : 'min-height:12rem;');
            @endphp
            <div x-data="{ played: false }" class="relative {{ $mCount === 1 && $vr < 1 ? 'bg-black' : '' }}" data-video-frame data-video-ratio="{{ number_format($vr, 3, '.', '') }}">
                <video x-ref="vid" data-watch-post="{{ $postId }}" src="{{ $url }}" poster="{{ $thumb !== $url ? $thumb : '' }}" class="{{ $vr < 1 && $mCount === 1 ? '' : 'w-full' }} {{ $mCount === 1 ? 'bg-black' : 'h-full object-cover' }}" @if($mCount === 1) style="{{ $vStyle }}" @endif controls playsinline preload="{{ $thumb !== $url ? 'none' : (auth()->check() && auth()->user()->data_saver ? 'none' : 'metadata') }}"
                       @unless($allowDl) controlsList="nodownload noremoteplayback" disablepictureinpicture oncontextmenu="return false" @endunless
                       x-on:play="played = true" x-on:ended="played = false"
                       x-on:play.once="fetch('/posts/{{ $postId }}/view',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}}).catch(()=>{})"></video>
                {{-- Toucher la vidéo ouvre l'environnement vidéo ; la barre du lecteur en bas reste accessible --}}
                <a href="{{ route('videos.fil', $postId) }}" data-video-ouvrir class="absolute inset-x-0 top-0 bottom-12 z-10"
                   aria-label="{{ __('Ouvrir cette vidéo en plein écran') }}"></a>

                {{-- Grande icône lecture au centre de la miniature ; disparaît dès que la vidéo démarre --}}
                <button type="button" x-show="!played" @click="$refs.vid.play()" class="absolute inset-0 m-auto z-20 w-16 h-16 rounded-full bg-black/55 text-white flex items-center justify-center backdrop-blur-sm hover:bg-black/70 transition" style="bottom:3rem" aria-label="{{ __('Lire la vidéo') }}">
                    <x-icon name="play" class="w-8 h-8 ml-1" />
                </button>

                {{-- Son : coupé au départ, comme sur Facebook ; le choix est retenu d'une vidéo à l'autre --}}
                <button type="button" data-video-son x-data="{ son: false }"
                        x-init="son = !!window.attasaVideoSon?.actif()"
                        x-on:video-son.window="son = $event.detail.actif"
                        x-on:click.stop.prevent="window.attasaVideoSon?.basculer()"
                        class="absolute bottom-3 right-3 z-20 w-9 h-9 rounded-full bg-black/55 text-white flex items-center justify-center backdrop-blur-sm hover:bg-black/75 transition"
                        x-bind:aria-label="son ? 'Couper le son' : trad('Activer le son')">
                    <x-icon name="volume-off" class="w-5 h-5" x-show="!son" />
                    <x-icon name="volume" class="w-5 h-5" x-show="son" x-cloak />
                </button>

                @if($va && $i === $premiereVideo)
                {{-- Rond « vidéos créées » et « créer » en bas à droite ; l'original en petit carré en bas à gauche --}}
                <x-video-actions :va="$va" :post="$source" variant="overlay" />
                @if($va['original'])<x-video-original :original="$va['original']" />@endif
                @endif

                <a href="{{ route('videos.fil', $postId) }}" data-video-ouvrir
                   class="absolute top-3 right-3 z-20 px-2.5 py-1.5 rounded-full bg-black/55 text-white text-xs font-semibold backdrop-blur-sm hover:bg-black/75 transition flex items-center gap-1">
                    <x-icon name="clapper" class="w-4 h-4" /> {{ __('Plein écran') }}
                </a>
            </div>
            @else
            @if($allowDl)
            <img src="{{ $mCount > 1 ? $thumb : $affiche }}" alt="Media {{ $i+1 }}"
                 class="w-full h-full object-cover cursor-pointer hover:opacity-95 transition"
                 loading="lazy" decoding="async"
                 onclick="window.open('{{ $url }}','_blank')">
            @else
            {{-- Téléchargement non autorisé par l'auteur : pas d'ouverture du fichier brut, pas de menu « enregistrer l'image » --}}
            <img src="{{ $mCount > 1 ? $thumb : $affiche }}" alt="Media {{ $i+1 }}" class="w-full h-full object-cover no-save" loading="lazy" decoding="async" draggable="false" oncontextmenu="return false">
            @endif
            @endif
        </div>
        @endforeach
    </div>
    </div>
    