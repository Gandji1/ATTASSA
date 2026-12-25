{{-- Composant Post Card Ultra-complet --}}
@props(['post', 'compact' => false, 'hideMedia' => false])

@php
$isModel   = $post instanceof \Illuminate\Database\Eloquent\Model;
$me        = auth()->user();
$user      = data_get($post, 'user');
$media     = data_get($post, 'media') ?? collect();
$poll      = data_get($post, 'poll');
$myRxn     = data_get($post, 'my_reaction') ?? data_get($post, 'user_reaction');
$rxnCount  = (int) (data_get($post, 'reactions_count') ?? data_get($post, 'reactions_total') ?? 0);
$cmtCount  = (int) (data_get($post, 'comments_count') ?? 0);
$shCount   = (int) (data_get($post, 'shares_count') ?? 0);
$viewCount = (int) ($isModel ? $post->total_views : (data_get($post, 'views_count') ?? 0));
$postId    = data_get($post, 'id');
$content   = (string) (data_get($post, 'content') ?? '');
$isPinned  = (bool) data_get($post, 'is_pinned');
$sharedPost= $isModel ? $post->sharedPost : data_get($post, 'shared_post');
$sharedGone= $isModel ? (bool) ($post->shared_unavailable ?? false) : false;
$isShared  = (bool) data_get($post, 'shared_post_id') || ! empty($sharedPost);
$feeling   = data_get($post, 'feeling');
$feelingEmoji = data_get($post, 'feeling_emoji');
$location  = data_get($post, 'location_name');
$bgColor   = data_get($post, 'background_color');
$mediaArr  = is_array($media) ? $media : (is_object($media) ? $media->toArray() : []);
$mCount    = count($mediaArr);
$isSponsored = (bool) data_get($post, 'is_sponsored');
// Annonce de la plateforme : la carte le dit clairement, personne ne la prend pour une publicité
$estAnnonce  = data_get($post, 'attachable_type') === \App\Models\SystemAnnouncement::class;
// Contenu réservé aux adultes : seuls l'auteur et ceux qui l'ont activé arrivent jusqu'ici ; l'aperçu reste
// masqué tant que la personne n'a pas touché la publication.
$estAdulte = (bool) data_get($post, 'is_sensitive');
$privacy   = data_get($post, 'privacy') ?? 'friends';
$editedAt  = data_get($post, 'edited_at');
$authorId  = data_get($user, 'id') ?? data_get($post, 'user_id');
$isMine    = $me && $authorId === $me->id;
$postable  = data_get($post, 'postable_type');
$isProfilePost = ! $isModel || $postable === \App\Models\User::class;
$commentsOff  = (bool) data_get($post, 'comments_disabled');
$reactionsOff = (bool) data_get($post, 'reactions_disabled');
// L'auteur choisit si les fichiers de sa publication (photo, vidéo, audio) peuvent être téléchargés
$allowDl      = (bool) data_get($post, 'allow_download', true);
$canComment = $me && ! $commentsOff && ($isModel ? $me->can('comment', $post) : true);
$canReact   = $me && ! $reactionsOff && ($isModel ? $me->can('react', $post) : true);
$canDelete  = $me && ($isModel ? $me->can('delete', $post) : (bool) data_get($post, 'can_delete'));
$shareTarget = ($isModel && $post->shared_post_id) ? $post->sharedPost : $post;
$canShare   = $me && $shareTarget && ($isModel ? $me->can('share', $shareTarget) : $privacy === 'public');
$privacyIcons = ['public' => ['globe',__('Public')], 'friends' => ['users',__('Amis')], 'only_me' => ['lock',__('Moi uniquement')], 'custom' => ['settings',__('Personnalisé')], 'page_followers' => ['megaphone',__('Abonnés de la page')]];
[$privIcon, $privLabel] = $privacyIcons[$privacy] ?? ['users',__('Amis')];
$custom = (array) (data_get($post, 'privacy_custom') ?? []);
$createdAt = data_get($post, 'created_at');
$whenText  = is_string($createdAt) ? $createdAt : ($createdAt?->diffForHumans() ?? '');
$profileKey = data_get($user, 'username') ?: $authorId;
$userName   = data_get($user, 'full_name') ?? data_get($user, 'name') ?? '';
$userAvatar = data_get($user, 'avatar_url') ?? data_get($user, 'avatar') ?? '/images/default-avatar.svg';
// Publication faite au nom d'une page : l'identité affichée est celle de la page (l'auteur n'est cité qu'à lui-même)
$pageEntity = ($isModel && $postable === \App\Models\Page::class && $post->relationLoaded('postable')) ? $post->postable : null;
if ($pageEntity) {
    $profileKey = null;
    $userName   = $pageEntity->name;
    $userAvatar = $pageEntity->avatar_url;
}
// Statistiques de la publication : auteur, équipe « insights » de la page, administrateurs de la plateforme
$canStats = $me && $isModel && ($isMine || $me->hasRole(['super-admin', 'admin']) || ($pageEntity && $pageEntity->userCan($me->id, 'insights')));
// « Enregistré » est déjà dans la requête du fil (Post::forViewer) ; sinon on interroge la base.
$isSaved = $me && $isModel
    ? (array_key_exists('is_saved', $post->getAttributes()) ? (bool) $post->is_saved : \App\Models\SavedPost::where(['user_id' => $me->id, 'post_id' => $postId])->exists())
    : false;
@endphp

<article class="post-card mb-3" id="post-{{ $postId }}" data-view-post="{{ $postId }}"@if($isMine) data-mine="1"@endif
         x-data="{...postManager({id:{{ $postId }}, content:@js($content), editedAt:@js($editedAt ? (string) $editedAt : null), privacy:@js($privacy), commentsDisabled:@js($commentsOff), reactionsDisabled:@js($reactionsOff), allowDownload:@js($allowDl), canChangePrivacy:@js($isMine && $isProfilePost), lists:@js(array_map('intval', $custom['lists'] ?? [])), except:@js(array_map('intval', $custom['except'] ?? [])), defaultPrivacy:@js($me?->privacy_posts_default ?? 'friends'), saved:@js($isSaved)}),
                  showComments:false, showShareMenu:false, rxnTotal:{{ $rxnCount }}, cmtTotal:{{ $cmtCount }}, shares:{{ $shCount }}, views:{{ $viewCount }},
                  get privIcon(){ return ({public:'globe',friends:'users',only_me:'lock',custom:'settings'})[this.privacy] || '{{ $privIcon }}' } }"
         x-on:reactions-changed="rxnTotal=$event.detail.total"
         x-on:comments-changed="cmtTotal=$event.detail.total"
         x-on:post-views.window="if ($event.detail.id === {{ $postId }}) views = Math.max(views, $event.detail.total)"
         itemscope itemtype="https://schema.org/SocialMediaPosting">

    {{-- Badge épinglé / sponsorisé --}}
    @if($isPinned)
    <div class="flex items-center gap-1.5 px-4 pt-3 pb-0 text-xs text-muted font-semibold">
        <x-icon name="pin" class="w-3.5 h-3.5" /> {{ __('Publication épinglée') }}
    </div>
    @endif
    {{-- Parution programmée : seul l'auteur voit sa publication avant l'heure dite --}}
    @php $parutionFuture = data_get($post, 'published_at'); @endphp
    @if($parutionFuture && \Illuminate\Support\Carbon::parse($parutionFuture)->isFuture())
    <div class="flex items-center gap-1.5 px-4 pt-3 pb-0 text-xs font-semibold" style="color:var(--c-primary)">
        <x-icon name="clock" class="w-3.5 h-3.5" /> Paraîtra le {{ \Illuminate\Support\Carbon::parse($parutionFuture)->translatedFormat('d/m/Y à H:i') }} — vous seul la voyez pour l'instant
    </div>
    @endif

    {{-- Header --}}
    <div class="post-header flex items-start gap-3">
        @if($user)
        <div class="relative">
            <a href="{{ $pageEntity ? route('pages.show', $pageEntity) : '/'.$profileKey }}">
                <img src="{{ $userAvatar }}" alt="{{ $userName }}" class="avatar avatar-lg" itemprop="image">
            </a>
            @if(data_get($user, 'is_online'))<div class="online-dot"></div>@endif
        </div>
        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-1 flex-wrap">
                <a href="{{ $pageEntity ? route('pages.show', $pageEntity) : '/'.$profileKey }}" class="font-bold hover:underline" itemprop="author">{{ $userName }}</a>
                @if($pageEntity ? $pageEntity->is_verified : data_get($user, 'is_verified'))<span class="verified-icon text-[10px]" title="{{ __('Compte vérifié') }}">✓</span>@endif
                @if($pageEntity && $isMine)<span class="text-xs text-muted">{{ __('· publié par vous') }}</span>@endif
                @if($feeling)<span class="text-sm text-muted">{{ __('se sent') }} <span class="font-medium">{{ $feelingEmoji }} {{ $feeling }}</span></span>@endif
                @if($location)<span class="text-sm text-muted inline-flex items-center gap-1"><x-icon name="map-pin" class="w-3.5 h-3.5" /> {{ $location }}</span>@endif
            </div>
            <div class="flex items-center gap-1.5 text-xs text-muted">
                @if($isSponsored)<span class="ad-label">{{ __('Sponsorisé') }}</span><span>·</span>@endif
                @if($estAnnonce)<span class="badge badge-success" style="padding:.1rem .45rem"><x-icon name="megaphone" class="inline-block w-3 h-3 align-[-0.1em]" /> {{ __('Épinglé par Attasa') }}</span><span>·</span>@endif
                @php $sujetCle = data_get($post, 'category'); $sujetNom = $sujetCle ? (config('targeting.interests.'.$sujetCle)[0] ?? null) : null; @endphp
                @if($sujetNom)
                {{-- Sujet choisi par l'auteur : un toucher ouvre le fil de ce sujet --}}
                <a href="{{ route('feed.index', ['sujet' => $sujetCle]) }}" class="badge badge-muted" style="padding:.1rem .45rem">{{ __($sujetNom) }}</a><span>·</span>
                @endif
                <a href="/posts/{{ $postId }}" class="hover:underline"><time itemprop="datePublished">{{ $whenText }}</time></a>
                <span x-show="editedAt" x-cloak title="{{ __('Cette publication a été modifiée') }}">{{ __('· modifiée') }}</span>
                <span>·</span>
                @if($isProfilePost)
                <span title="{{ $privLabel }}" class="inline-flex">
                    <span x-show="privIcon==='globe'" @if($privIcon!=='globe') x-cloak @endif><x-icon name="globe" class="w-3.5 h-3.5" /></span>
                    <span x-show="privIcon==='users'" @if($privIcon!=='users') x-cloak @endif><x-icon name="users" class="w-3.5 h-3.5" /></span>
                    <span x-show="privIcon==='lock'" @if($privIcon!=='lock') x-cloak @endif><x-icon name="lock" class="w-3.5 h-3.5" /></span>
                    <span x-show="privIcon==='settings' || privIcon==='megaphone'" @if(! in_array($privIcon,['settings','megaphone'])) x-cloak @endif><x-icon name="settings" class="w-3.5 h-3.5" /></span>
                </span>
                @else
                <span title="{{ $privLabel }}" class="inline-flex"><x-icon :name="$privIcon" class="w-3.5 h-3.5" /></span>
                @endif
            </div>
        </div>
        @endif

        {{-- Menu options ••• --}}
        @auth
        <div class="relative" x-data="{open:false}" @click.outside="open=false">
            <button @click="open=!open" class="btn btn-icon btn-ghost" aria-label="{{ __('Options') }}">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="19" r="1.5"/></svg>
            </button>
            <div x-show="open" x-cloak class="dropdown-menu" style="min-width:13rem" @click="open=false">
                @if($isMine || ($isModel && $pageEntity && $me && $me->can('update', $post)))
                    <button @click="openEdit()" class="dropdown-item"><x-icon name="pencil" class="w-4 h-4" /> {{ __('Modifier') }}</button>
                @endif
                @if($isMine)
                    @if($isProfilePost)
                        @if($isPinned)
                        <button onclick="act('/posts/{{ $postId }}/unpin').then(()=>location.reload())" class="dropdown-item"><x-icon name="pin" class="w-4 h-4" /> {{ __('Désépingler') }}</button>
                        @else
                        <button onclick="act('/posts/{{ $postId }}/pin').then(()=>location.reload())" class="dropdown-item"><x-icon name="pin" class="w-4 h-4" /> {{ __('Épingler sur mon profil') }}</button>
                        @endif
                    @endif
                    <button onclick="openBoost({{ $postId }})" data-min="{{ config('monetization.ads.boost_min_budget') }}" data-cpm="{{ config('monetization.ads.cpm') }}" data-phone="{{ $me->phone }}" class="dropdown-item boost-open"><x-icon name="rocket" class="w-4 h-4" /> {{ __('Booster') }}</button>
                @endif
                @if($me && ($allowDl || $isMine))
                    @foreach(array_slice(array_values(array_filter($mediaArr, fn ($mm) => in_array($mm['type'] ?? '', ['image','video','audio'], true))), 0, 4) as $di => $dm)
                    <a href="/posts/{{ $postId }}/download/{{ $dm['id'] }}" class="dropdown-item" data-no-progress download><x-icon name="download" class="w-4 h-4" /> Télécharger {{ ['video' => 'la vidéo', 'audio' => "l'audio", 'image' => "l'image"][$dm['type']] }}@if($mCount > 1) {{ $di + 1 }}@endif</a>
                    @endforeach
                @endif
                <button @click="toggleSave()" class="dropdown-item"><x-icon name="star" class="w-4 h-4" /><span x-text="saved ? 'Retirer des favoris' : trad('Ajouter aux favoris')">{{ __('Ajouter aux favoris') }}</span></button>
                @if(! $isMine)
                    <button @click="hide()" class="dropdown-item"><x-icon name="eye-off" class="w-4 h-4" /> {{ __('Masquer cette publication') }}</button>
                    @if($authorId && ! $pageEntity)
                    <button onclick="act('/users/{{ $authorId }}/mute').then(()=>{toast('Vous ne verrez plus ses publications','success');document.querySelectorAll('#post-{{ $postId }}').forEach(e=>e.remove())})" class="dropdown-item"><x-icon name="bell-off" class="w-4 h-4" /> {{ __('Masquer les publications de') }} {{ e(data_get($user,'first_name') ?? 'cette personne') }}</button>
                    @endif
                    <button onclick="reportContent('App\\Models\\Post',{{ $postId }})" class="dropdown-item danger"><x-icon name="flag" class="w-4 h-4" /> {{ __('Signaler') }}</button>
                @endif
                @if($canDelete)
                    <button @click="remove()" class="dropdown-item danger"><x-icon name="trash" class="w-4 h-4" /> {{ __('Supprimer') }}</button>
                @endif
                <div class="dropdown-divider"></div>
                <button onclick="navigator.clipboard?.writeText('{{ url('/posts/'.$postId) }}').then(()=>toast(trad('Lien copié !'),'success'))" class="dropdown-item"><x-icon name="link" class="w-4 h-4" /> {{ __('Copier le lien') }}</button>
            </div>
        </div>
        @endauth
    </div>

    {{-- Contenu texte : au-delà de 4 lignes, le texte est replié et « Lire plus » le déploie sur place --}}
    <div class="post-body mt-2" itemprop="text" x-show="content" @if($content === '') x-cloak @endif
         x-data="{ full: false, long: false }"
         x-init="$nextTick(() => { const p = $refs.txt; if (p) long = p.scrollHeight > p.clientHeight + 4; })">
        @if($bgColor)
        <div class="rounded-xl p-6 text-center font-bold text-lg" style="background:{{ $bgColor }};color:white;min-height:8rem;display:flex;align-items:center;justify-content:center" x-text="content">{{ $content }}</div>
        @else
        <p x-ref="txt" class="text-sm leading-relaxed post-clamp" :class="full ? 'post-open' : ''" x-html="richText(content)">{!! \App\Support\RichText::html($content) !!}</p>
        <button type="button" x-show="long" x-cloak class="text-sm font-semibold text-primary hover:underline mt-0.5"
                @click="full = !full; if (!full) $refs.txt.scrollIntoView({ block: 'nearest' })" data-read-more
                x-text="full ? 'Lire moins' : trad('Lire plus')">{{ __('Lire plus') }}</button>
        @endif
    </div>

    {{-- Objet publié ailleurs (annonce, offre d'emploi, avis, événement) --}}
    @if($isModel && in_array($post->type, \App\Services\FeedAnnouncementService::TYPES, true))
        <x-post-attachment :post="$post" />
    @endif

    {{-- Médias --}}
    @if($mCount > 0 && ! $hideMedia)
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
    @endif

    {{-- Créer à partir d'une vidéo ou d'un audio : duo, collage, utiliser le son — pour toute vidéo ou tout audio publié (pas seulement les reels), et lien vers les vidéos déjà créées --}}
    @php
        $publie = $isModel && ! $isShared && $post->type !== 'reel' ? collect($mediaArr)->pluck('type') : collect();
        $aVideo = $publie->contains('video') || $publie->contains('audio');
        $audioSeul = $aVideo && ! $publie->contains('video');
        $peutCreer = $aVideo && $me && ($allowDl || $isMine);
        $nbCreations = (int) data_get($post, 'creations_count', 0);
        $reelOrig = data_get($post, 'creations_reel_id');
    @endphp
    @if($aVideo && ($peutCreer || ($nbCreations > 0 && $reelOrig)))
    <div class="px-4 py-2 flex items-center gap-2 text-sm" data-video-creations x-data="{ cm:false, prep:false }">
        @if($nbCreations > 0 && $reelOrig)
        <a href="{{ route('reels.creations', $reelOrig) }}" class="inline-flex items-center gap-2 rounded-full pr-3 hover:bg-hover transition" data-creations-link title="{{ $nbCreations }} vidéo{{ $nbCreations > 1 ? 's' : '' }} créée{{ $nbCreations > 1 ? 's' : '' }} à partir de celle-ci" aria-label="{{ $nbCreations }} vidéo{{ $nbCreations > 1 ? 's' : '' }} créée{{ $nbCreations > 1 ? 's' : '' }} à partir de celle-ci">
            <img src="{{ data_get($user, 'avatar_url') ?? data_get($user, 'avatar') ?? '/images/default-avatar.svg' }}" alt="{{ data_get($user, 'full_name') ?? data_get($user, 'name') }}" class="w-7 h-7 rounded-full object-cover ring-2 ring-white dark:ring-gray-800" loading="lazy">
            <span class="font-semibold text-primary">{{ $nbCreations }}</span>
        </a>
        @endif
        @if($peutCreer)
        @if($audioSeul)<span class="text-xs text-muted ml-auto" x-show="prep" x-cloak role="status">{{ __('Préparation de l\'audio…') }}</span>@endif
        <div class="relative ml-auto">
            <button type="button" class="{{ $audioSeul ? 'h-9 px-3 gap-2 text-sm font-semibold' : 'w-9 h-9' }} rounded-full bg-primary/10 text-primary flex items-center justify-center hover:bg-primary/20 transition" data-create-from-video @click="cm=!cm" @keydown.escape.window="cm=false" aria-haspopup="true" :aria-expanded="cm" title="{{ $audioSeul ? __('Créer avec cet audio') : __('Créer avec cette vidéo') }}" aria-label="{{ $audioSeul ? __('Créer avec cet audio : duo, collage, son') : __('Créer avec cette vidéo : duo, collage, son') }}">
                <x-icon name="swoosh" class="w-5 h-5" />@if($audioSeul)<span>{{ __('Créer une vidéo') }}</span>@endif
            </button>
            <div x-show="cm" x-cloak @click.outside="cm=false" class="absolute right-0 bottom-full mb-1 z-20 w-60 rounded-xl shadow-lg border bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-gray-100 overflow-hidden" role="menu">
                <a role="menuitem" style="color:inherit" href="{{ route('reels.create', ['mode' => 'duet', 'post' => $postId]) }}" @click="prep=true; cm=false" class="block px-4 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-700"><b>{{ __('Duo') }}</b><br><span class="text-xs text-muted">{{ $audioSeul ? __('Votre vidéo à côté de cet audio') : __('Votre vidéo à côté de celle-ci') }}</span></a>
                <a role="menuitem" style="color:inherit" href="{{ route('reels.create', ['mode' => 'stitch', 'post' => $postId]) }}" @click="prep=true; cm=false" class="block px-4 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-700"><b>{{ __('Collage') }}</b><br><span class="text-xs text-muted">{{ $audioSeul ? __('Un extrait de cet audio, puis votre vidéo') : __('Un extrait de celle-ci, puis la vôtre') }}</span></a>
                <a role="menuitem" style="color:inherit" href="{{ route('reels.create', ['mode' => 'sound', 'post' => $postId]) }}" @click="prep=true; cm=false" class="block px-4 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-700"><b>{{ __('Utiliser ce son') }}</b><br><span class="text-xs text-muted">{{ $audioSeul ? __('Filmez avec cet audio') : __('Filmez avec le son de cette vidéo') }}</span></a>
            </div>
        </div>
        @endif
    </div>
    @endif

    {{-- Publication partagée --}}
    @if($isShared)
    <div class="mx-4 my-2 border rounded-xl overflow-hidden" style="border-color:var(--c-border)">
        @if($sharedPost)
        @php
            $su = data_get($sharedPost, 'user');
            $sMedia = data_get($sharedPost, 'media');
            $sMediaArr = is_array($sMedia) ? $sMedia : (is_object($sMedia) ? $sMedia->toArray() : []);
            $sFirst = $sMediaArr[0] ?? null;
        @endphp
        <a href="/posts/{{ data_get($sharedPost, 'id') }}" class="block hover:bg-hover transition">
            @if($sFirst && ($sFirst['type'] ?? '') === 'image')
            <img src="{{ $sFirst['url'] ?? '' }}" class="w-full max-h-72 object-cover" loading="lazy" alt="">
            @endif
            <div class="p-3 bg-surface">
                @if($su)
                <div class="flex items-center gap-2 mb-2">
                    <img src="{{ data_get($su, 'avatar_url') ?? data_get($su, 'avatar') ?? '/images/default-avatar.svg' }}" class="avatar avatar-sm">
                    <span class="font-semibold text-sm">{{ data_get($su, 'full_name') ?? data_get($su, 'name') }}</span>
                </div>
                @endif
                <p class="text-sm text-muted line-clamp-3">{{ \Illuminate\Support\Str::limit((string) data_get($sharedPost, 'content'), 300) }}</p>
            </div>
        </a>
        @else
        <div class="p-4 bg-surface text-sm text-muted flex items-center gap-2">
            <x-icon name="lock" class="w-4 h-4" /> {{ __('Ce contenu n\'est plus disponible ou vous n\'avez pas l\'autorisation de le voir.') }}
        </div>
        @endif
    </div>
    @endif

    {{-- Sondage --}}
    @if($poll)
    @php
        $pollModel = is_array($poll) ? null : $poll;
        $pollModel?->loadMissing('options');
        $pollArr = is_array($poll) ? $poll : $poll->toArray();
        // Choix déjà faits par le membre : le sondage s'affiche avec ses résultats dès le chargement
        $myVotes = ($pollModel && auth()->check())
            ? \App\Models\PollVote::where('poll_id', $pollModel->id)->where('user_id', auth()->id())->pluck('poll_option_id')->all()
            : (array) ($pollArr['my_votes'] ?? []);
        $pollEnded = $pollModel ? $pollModel->isExpired() : false;
    @endphp
    <div class="post-body mt-2" data-poll="{{ $pollArr['id'] ?? 0 }}" x-data="pollVote({{ $pollArr['id'] ?? 0 }}, {{ json_encode($pollArr['options'] ?? []) }}, {{ json_encode($myVotes) }}, {{ json_encode((bool) ($pollArr['multiple_choice'] ?? false)) }})">
        <p class="font-semibold text-sm mb-3">{{ $pollArr['question'] ?? '' }}</p>
        <div class="space-y-2">
            <template x-for="opt in options" :key="opt.id">
                <button @click="vote(opt.id)"
                        :disabled="loading || @json($pollEnded) || (voted && !multiple)"
                        class="poll-option w-full text-left">
                    <div class="poll-fill" :style="{width: (voted || @json($pollEnded)) ? pct(opt)+'%' : '0%'}"></div>
                    <div class="poll-text">
                        <span class="flex items-center gap-2">
                            <span x-show="mine.includes(opt.id)" class="text-primary">✓</span>
                            <span x-text="opt.text"></span>
                        </span>
                        <span x-show="voted || @json($pollEnded)" class="font-bold text-xs" x-text="pct(opt)+'%'"></span>
                    </div>
                </button>
            </template>
        </div>
        <p class="text-xs text-muted mt-2"><span x-text="totalVotes+' vote'+(totalVotes>1?'s':'')"></span>@if($pollEnded) · Sondage terminé @elseif(! empty($pollArr['ends_at'])) · Se termine {{ \Carbon\Carbon::parse($pollArr['ends_at'])->diffForHumans() }} @endif @if($pollArr['multiple_choice'] ?? false) · Plusieurs réponses possibles @endif</p>
    </div>
    @endif

    {{-- Stats réactions/commentaires/partages --}}
    <div class="post-stats px-4 py-1">
        <span class="text-sm text-muted"><span x-show="rxnTotal > 0">👍❤️ <span x-text="rxnTotal">{{ $rxnCount }}</span></span></span>
        <div class="flex gap-4 text-sm text-muted">
            @if($isMine && $isModel)
            {{-- L'auteur : toucher l'œil affiche à droite la liste de ceux qui ont regardé --}}
            <button type="button" class="inline-flex items-center gap-1 hover:underline" data-views @click="$dispatch('qui-a-vu', { id: {{ $postId }}, oeil: $el })" title="{{ __('Voir qui regarde') }}"><x-icon name="eye" class="inline-block w-[1.1em] h-[1.1em]" /> <span x-text="window.compactNumber(views)">{{ number_format($viewCount, 0, ',', ' ') }}</span> <span class="sr-only">{{ __('vues') }}</span></button>
            @else
            <span class="inline-flex items-center gap-1" data-views title="{{ __('Nombre de vues') }}"><x-icon name="eye" class="inline-block w-[1.1em] h-[1.1em]" /> <span x-text="window.compactNumber(views)">{{ number_format($viewCount, 0, ',', ' ') }}</span> <span class="sr-only">{{ __('vues') }}</span></span>
            @endif
            <button x-show="cmtTotal > 0" @click="{{ $me ? 'showComments=!showComments' : "\$store.login.ask('lire les commentaires')" }}" class="hover:underline"><span x-text="cmtTotal">{{ $cmtCount }}</span> {{ __('commentaire') }}<span x-show="cmtTotal > 1">s</span></button>
            <span x-show="shares > 0"><span x-text="shares">{{ $shCount }}</span> {{ __('partage') }}<span x-show="shares > 1">s</span></span>
        </div>
    </div>

    {{-- Ses propres publications vidéo ou audio : durée réellement jouée par les autres, et le total de tous ses contenus --}}
    @php
        $contientVideo = collect($mediaArr)->contains(fn ($mm) => data_get($mm, 'type') === 'video');
        $contientAudio = collect($mediaArr)->contains(fn ($mm) => data_get($mm, 'type') === 'audio');
    @endphp
    @if($isMine && $isModel && ($contientVideo || $contientAudio))
    @php
        $cartes = app(\App\Services\WatchTimeService::class)->pourCartes($me->id);
        $ici = $cartes['posts'][$postId] ?? ['seconds' => 0, 'plays' => 0];
        $tous = $cartes['totaux'];
    @endphp
    <p class="px-4 pb-1 text-xs text-muted" data-watch-summary>
        @if($contientVideo)
            <b>{{ __('Vidéo') }}</b> · {{ \App\Services\WatchTimeService::humain($ici['seconds']) }} {{ __('de visionnage') }} · {{ number_format($ici['plays'], 0, ',', ' ') }} {{ __('lectures') }}
            <span class="block">{{ __('Total de toutes vos vidéos') }} : <b>{{ number_format($tous['video_minutes'], 0, ',', ' ') }}</b> {{ __('minutes de visionnage') }} · <b>{{ number_format($tous['video_views'], 0, ',', ' ') }}</b> {{ __('vues') }}</span>
        @else
            <b>{{ __('Audio') }}</b> · {{ number_format($ici['plays'], 0, ',', ' ') }} {{ __('écoutes') }} · {{ \App\Services\WatchTimeService::humain($ici['seconds']) }} {{ __('d\'écoute') }}
            <span class="block">{{ __('Total de tous vos audios') }} : <b>{{ number_format($tous['audio_minutes'], 0, ',', ' ') }}</b> {{ __('minutes d\'écoute') }} · <b>{{ number_format($tous['audio_plays'], 0, ',', ' ') }}</b> {{ __('écoutes') }}</span>
        @endif
    </p>
    @endif

    {{-- Actions --}}
    <div class="post-footer">
        <div class="post-actions">
            {{-- Statistiques : en bas à gauche (auteur, équipe de la page, administrateurs) → ouvre le panneau de statistiques --}}
            @if($canStats)
            <button type="button" class="post-action-btn post-action-stats" data-post-stats-btn @click="$dispatch('open-post-stats', { id: {{ $postId }} })" title="{{ __('Statistiques de la publication') }}" aria-label="{{ __('Statistiques') }}">
                <x-icon name="chart" class="w-5 h-5" /> <span>{{ __('Statistiques') }}</span>
            </button>
            @endif
            {{-- Booster : visible sous la publication (auteur d'une publication publique parue) ; le menu ⋯ garde aussi l'entrée --}}
            @if($isMine && $isModel && $privacy === 'public' && ! ($post->published_at && $post->published_at->isFuture()))
            <button type="button" class="post-action-btn post-action-boost boost-open" onclick="openBoost({{ $postId }})" data-min="{{ config('monetization.ads.boost_min_budget') }}" data-cpm="{{ config('monetization.ads.cpm') }}" data-phone="{{ $me->phone }}" title="{{ __('Booster : montrer cette publication à plus de monde') }}" aria-label="{{ __('Booster') }}">
                <x-icon name="rocket" class="w-5 h-5" /> <span>{{ __('Booster') }}</span>
            </button>
            @endif
            @guest
            {{-- Visiteur sans compte : les boutons sont visibles, mais chaque action invite à se connecter --}}
            <div class="flex-1" x-data="{ bar:false, touch: window.matchMedia('(hover: none)').matches, emojis:['👍','❤️','😂','😮','😢','😡','🙏'] }" @mouseleave="if(!touch) bar=false" @click.outside="bar=false">
                <div class="relative">
                    <button type="button" class="post-action-btn w-full" @mouseenter="if(!touch) bar=true" @click="touch ? bar=!bar : $store.login.ask('réagir à cette publication')">
                        <x-icon name="thumbs-up" class="w-5 h-5" /> <span>{{ __('J\'aime') }}</span>
                    </button>
                    <div x-show="bar" x-cloak class="reactions-bar" @mouseenter="bar=true" style="bottom:calc(100% + 6px);top:auto;left:0;right:auto">
                        <template x-for="e in emojis" :key="e">
                            <div class="relative group" @click.stop="bar=false;$store.login.ask('réagir à cette publication')"><span class="reaction-emoji" x-text="e"></span></div>
                        </template>
                    </div>
                </div>
            </div>
            @if(! $commentsOff)
            <button type="button" class="post-action-btn flex-1" @click="$store.login.ask('commenter')">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                {{ __('Commenter') }}
            </button>
            @endif
            @if($privacy === 'public' && $isModel)
            <div class="flex-1 relative" x-data="{ o:false }" @click.outside="o=false">
                <button type="button" class="post-action-btn w-full" @click="o=!o">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
                    <span class="post-action-label">{{ __('Partager') }}</span>
                </button>
                <div x-show="o" x-cloak class="dropdown-menu" style="bottom:calc(100% + 6px);top:auto;left:50%;transform:translateX(-50%)" @click="o=false">
                    <x-share-menu :subject="$shareTarget" variant="menu" />
                </div>
            </div>
            @endif
            <button type="button" class="post-action-btn" @click="$store.login.ask('ajouter aux favoris')" title="{{ __('Ajouter aux favoris') }}">
                <x-icon name="star" class="w-5 h-5" /> <span class="hidden sm:inline">{{ __('Favori') }}</span>
            </button>
            @endguest
            @auth
            {{-- Réaction --}}
            @if($canReact)
            <div class="flex-1" x-data="reactions({{ $postId }}, @js($myRxn), {{ $rxnCount }})" @mouseleave="if(!touch) showBar=false" @click.outside="showBar=false">
                <div class="relative">
                    <button class="post-action-btn w-full" :class="myReaction ? 'text-primary font-semibold' : ''" @mouseenter="if(!touch) showBar=true" @touchstart.passive="startPress()" @touchend="endPress()" @contextmenu.prevent @click="quickReact()">
                        <span x-text="activeEmoji">👍</span>
                        <span x-text="activeLabel">{{ __('J\'aime') }}</span>
                    </button>
                    <div x-show="showBar" x-cloak class="reactions-bar" @mouseenter="showBar=true" @mouseleave="if(!touch) showBar=false" style="bottom:calc(100% + 6px);top:auto;left:0;right:auto">
                        <template x-for="e in emojis" :key="e.type">
                            <div class="relative group" @click.stop="react(e.type)">
                                <span class="reaction-emoji" :class="myReaction===e.type?'ring-2 ring-primary rounded-full':''"><span x-text="e.emoji"></span></span>
                                <span class="absolute bottom-full left-1/2 -translate-x-1/2 mb-1 bg-ink text-card text-[10px] font-semibold px-1.5 py-0.5 rounded-md opacity-0 group-hover:opacity-100 whitespace-nowrap pointer-events-none" x-text="e.label"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
            @elseif($reactionsOff)
            <div class="flex-1 text-center text-xs text-muted py-2" title="{{ __('L\'auteur a désactivé les réactions') }}">{{ __('Réactions désactivées') }}</div>
            @endif

            {{-- Commentaire --}}
            @if(! $commentsOff)
            <button class="post-action-btn flex-1" data-commenter @click="showComments=!showComments; window._commenter = showComments ? {{ $postId }} : null">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                {{ __('Commenter') }}
            </button>
            @else
            <div class="flex-1 text-center text-xs text-muted py-2" title="{{ __('L\'auteur a désactivé les commentaires') }}">{{ __('Commentaires désactivés') }}</div>
            @endif

            {{-- Partager --}}
            @if($canShare)
            <div class="relative flex-1" @click.outside="showShareMenu=false">
                <button class="post-action-btn w-full" @click="showShareMenu=!showShareMenu">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
                    <span class="post-action-label">{{ __('Partager') }}</span>
                </button>
                <div x-show="showShareMenu" x-cloak class="dropdown-menu" style="bottom:calc(100% + 6px);top:auto;left:50%;transform:translateX(-50%)" @click="showShareMenu=false">
                    <button @click="shareOpen=true" class="dropdown-item"><x-icon name="user" class="w-4 h-4" /> {{ __('Partager sur mon profil…') }}</button>
                    <button @click="partagerDansStory()" class="dropdown-item" data-partage-story><x-icon name="camera" class="w-4 h-4" /> {{ __('Partager dans ma story') }}</button>
                    @if($isModel && $privacy === 'public')
                        {{-- Vers l'extérieur : le lien pointe sur l'aperçu public, que les
                             réseaux sociaux savent lire pour afficher l'image et le texte. --}}
                        <div class="dropdown-divider"></div>
                        <x-share-menu :subject="$shareTarget" variant="menu" />
                    @else
                        {{-- Publication non publique : comportement d'origine conservé
                             (partage natif du téléphone, sinon copie du lien). --}}
                        <button onclick="navigator.share?navigator.share({url:'{{ url('/posts/'.$postId) }}'}).catch(()=>{}):(navigator.clipboard?.writeText('{{ url('/posts/'.$postId) }}').then(()=>toast(trad('Lien copié !'),'success')))" class="dropdown-item"><x-icon name="link" class="w-4 h-4" /> {{ __('Copier le lien') }}</button>
                    @endif
                </div>
            </div>
            @endif

            @endauth
            {{-- Favori --}}
            @auth
            <button type="button" class="post-action-btn" :class="saved ? 'text-amber-500 font-semibold' : ''" @click="toggleSave()" :aria-pressed="saved" title="{{ __('Ajouter aux favoris') }}">
                <span x-show="!saved"><x-icon name="star" class="w-5 h-5" /></span><span x-show="saved" x-cloak><x-icon name="star-fill" class="w-5 h-5" /></span>
                <span class="hidden sm:inline">{{ __('Favori') }}</span>
            </button>
            @endauth
        </div>

        {{-- Zone de commentaires --}}
        @if(! $commentsOff)
        <div x-show="showComments" x-cloak x-collapse class="pt-3 border-t" style="border-color:var(--c-border)"
             x-data="commentThread({{ $postId }}, {{ $me?->id ?? 0 }}, {{ $cmtCount }}, @js($canComment))" x-effect="if (showComments) open()">
            <div x-show="loading && !loaded" class="text-sm text-muted text-center py-3">{{ __('Chargement…') }}</div>
            <div x-show="loaded && !items.length" x-cloak class="text-sm text-muted text-center py-3">{{ __('Aucun commentaire pour l\'instant.') }}</div>

            <div class="space-y-3 mb-3">
                <template x-for="c in items" :key="c.id">
                    <div>
                        {{-- Commentaire racine --}}
                        <div class="flex gap-2">
                            <a :href="c.user.url"><img :src="c.user.avatar" class="avatar avatar-sm flex-shrink-0 mt-0.5" alt=""></a>
                            <div class="flex-1 min-w-0">
                                <div class="inline-block max-w-full bg-hover rounded-2xl px-3 py-2">
                                    <div class="flex items-center gap-1 text-sm">
                                        <a :href="c.user.url" class="font-semibold hover:underline" x-text="c.user.name"></a>
                                        <span x-show="c.user.verified" class="verified-icon text-[10px]">✓</span>
                                        <span x-show="c.is_pinned" title="{{ __('Épinglé par l\'auteur') }}"><x-icon name="pin" class="w-3 h-3 inline" /></span>
                                        <span x-show="c.is_hot && !c.is_pinned" x-cloak class="text-xs font-semibold text-orange-600" title="{{ __('Ce commentaire fait réagir') }}"><x-icon name="flame" class="w-3 h-3 inline" /> {{ __('Fait réagir') }}</span>
                                    </div>
                                    <template x-if="editing !== c.id">
                                        <p class="text-sm break-words" x-html="rich(c.content)"></p>
                                    </template>
                                    <template x-if="editing === c.id">
                                        <div>
                                            <textarea x-model="editText" class="input text-sm w-full" rows="2" maxlength="8000" @keydown.enter.prevent="if(!$event.shiftKey) saveEdit(c)" @keydown.escape="editing=null"></textarea>
                                            <div class="flex gap-2 mt-1 text-xs"><button class="text-primary font-semibold" @click="saveEdit(c)">{{ __('Enregistrer') }}</button><button class="text-muted" @click="editing=null">{{ __('Annuler') }}</button></div>
                                        </div>
                                    </template>
                                    <img x-show="c.gif_url" :src="c.gif_url" class="rounded-lg mt-1 max-h-40" alt="" loading="lazy">
                                </div>
                                <div class="flex items-center gap-3 text-xs text-muted mt-0.5 px-1 relative" :class="c.pending ? 'pending-send' : ''">
                                    <span x-text="c.created_human"></span>
                                    <span x-show="c.pending" x-cloak class="pending-chip" title="{{ __('Sera envoyé dès le retour de la connexion') }}">{{ __('en attente d\'envoi') }}</span>
                                    <span x-show="c.edited">{{ __('· modifié') }}</span>
                                    <button class="font-semibold hover:underline" :class="c.my_reaction ? 'text-primary' : ''" @click="react(c, c.my_reaction || 'like')" @contextmenu.prevent="pickerFor = pickerFor===c.id ? null : c.id" @dblclick="pickerFor = pickerFor===c.id ? null : c.id"
                                            x-text="c.my_reaction ? 'J\'aime ✓' : 'J\'aime'"></button>
                                    <span x-show="c.reactions_total > 0" x-text="'👍 ' + c.reactions_total"></span>
                                    <button x-show="canComment" class="font-semibold hover:underline" @click="startReply(c)">{{ __('Répondre') }}</button>
                                    <a x-show="c.video_reply" x-cloak :href="c.video_reply && c.video_reply.url" class="font-semibold text-primary hover:underline"><x-icon name="clapper" class="w-3 h-3 inline" /> <span x-text="c.video_reply && c.video_reply.count > 1 ? 'Réponses vidéo (' + c.video_reply.count + ')' : trad('Réponse vidéo')"></span></a>
                                    <div x-show="pickerFor === c.id" x-cloak class="absolute bottom-full left-8 bg-white shadow-lg rounded-full px-2 py-1 flex gap-1 z-10" @click.outside="pickerFor=null">
                                        <template x-for="r in reactionTypes" :key="r[0]"><button class="text-lg hover:scale-125 transition" @click="react(c, r[0])" x-text="r[1]"></button></template>
                                    </div>
                                    <span class="relative" x-data="{m:false}" @click.outside="m=false">
                                        <button class="hover:underline" @click="m=!m" aria-label="{{ __('Plus') }}">⋯</button>
                                        <span x-show="m" x-cloak class="absolute right-0 mt-1 w-56 bg-white border rounded-lg shadow-lg z-20 py-1 text-xs text-ink" @click="m=false">
                                            <button x-show="c.can_edit" class="block w-full text-left px-3 py-1.5 hover:bg-gray-50" @click="startEdit(c)"><x-icon name="pencil" class="w-4 h-4 inline" /> {{ __('Modifier') }}</button>
                                            <a x-show="c.can_video_reply" x-cloak :href="'/reels/create?mode=reply&comment=' + c.id" class="block w-full text-left px-3 py-1.5 hover:bg-gray-50" style="color:inherit"><x-icon name="clapper" class="w-4 h-4 inline" /> {{ __('Répondre par une vidéo') }}</a>
                                            <button x-show="c.can_pin" class="block w-full text-left px-3 py-1.5 hover:bg-gray-50" @click="togglePin(c)" x-text="c.is_pinned ? trad('Désépingler') : trad('Épingler')"></button>
                                            <button x-show="c.can_delete" class="block w-full text-left px-3 py-1.5 hover:bg-gray-50 text-red-600" @click="remove(c)"><x-icon name="trash" class="w-4 h-4 inline" /> {{ __('Supprimer') }}</button>
                                            <button x-show="c.user.id !== meId" class="block w-full text-left px-3 py-1.5 hover:bg-gray-50" @click="report(c)"><x-icon name="flag" class="w-4 h-4 inline" /> {{ __('Signaler') }}</button>
                                        </span>
                                    </span>
                                </div>

                                {{-- Réponses --}}
                                <button x-show="c.replies_count > 0 && !c.showReplies" class="text-xs font-semibold text-muted hover:underline mt-1 px-1" @click="toggleReplies(c)" x-text="'↳ Voir ' + c.replies_count + ' réponse' + (c.replies_count > 1 ? 's' : '')"></button>
                                <div x-show="c.showReplies" x-cloak class="mt-2 space-y-2">
                                    <template x-for="r in c.replies" :key="r.id">
                                        <div class="flex gap-2">
                                            <a :href="r.user.url"><img :src="r.user.avatar" class="avatar avatar-xs flex-shrink-0 mt-0.5" alt=""></a>
                                            <div class="flex-1 min-w-0">
                                                <div class="inline-block max-w-full bg-hover rounded-2xl px-3 py-1.5">
                                                    <a :href="r.user.url" class="font-semibold text-sm hover:underline" x-text="r.user.name"></a>
                                                    <template x-if="editing !== r.id"><p class="text-sm break-words" x-html="rich(r.content)"></p></template>
                                                    <template x-if="editing === r.id">
                                                        <div>
                                                            <textarea x-model="editText" class="input text-sm w-full" rows="2" maxlength="8000" @keydown.enter.prevent="if(!$event.shiftKey) saveEdit(r)" @keydown.escape="editing=null"></textarea>
                                                            <div class="flex gap-2 mt-1 text-xs"><button class="text-primary font-semibold" @click="saveEdit(r)">{{ __('Enregistrer') }}</button><button class="text-muted" @click="editing=null">{{ __('Annuler') }}</button></div>
                                                        </div>
                                                    </template>
                                                </div>
                                                <div class="flex items-center gap-3 text-xs text-muted mt-0.5 px-1">
                                                    <span x-text="r.created_human"></span>
                                                    <span x-show="r.edited">{{ __('· modifié') }}</span>
                                                    <button class="font-semibold hover:underline" :class="r.my_reaction ? 'text-primary' : ''" @click="react(r, r.my_reaction || 'like')" x-text="r.my_reaction ? 'J\'aime ✓' : 'J\'aime'"></button>
                                                    <span x-show="r.reactions_total > 0" x-text="'👍 ' + r.reactions_total"></span>
                                                    <button x-show="canComment" class="font-semibold hover:underline" @click="startReply(r, r.user.url.replace('/',''))">{{ __('Répondre') }}</button>
                                                    <a x-show="r.video_reply" x-cloak :href="r.video_reply && r.video_reply.url" class="font-semibold text-primary hover:underline"><x-icon name="clapper" class="w-3 h-3 inline" /> {{ __('Réponse vidéo') }}</a>
                                                    <a x-show="r.can_video_reply" x-cloak :href="'/reels/create?mode=reply&comment=' + r.id" class="hover:underline" style="color:inherit">{{ __('Répondre par vidéo') }}</a>
                                                    <button x-show="r.can_edit" class="hover:underline" @click="startEdit(r)">{{ __('Modifier') }}</button>
                                                    <button x-show="r.can_delete" class="hover:underline text-red-600" @click="remove(r)">{{ __('Supprimer') }}</button>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>

                                {{-- Zone de réponse --}}
                                <div x-show="replyTo === c.id" x-cloak class="flex gap-2 mt-2">
                                    <div class="flex-1 relative">
                                        <input :id="'reply-input-{{ $postId }}'" type="text" x-model="replyText" maxlength="8000" placeholder="{{ __('Écrire une réponse…') }}" class="input text-sm w-full" style="border-radius:var(--r-full)" @input="detectMention($el, 'replyText')" @keydown="mentionKey($event)" @keydown.enter.prevent="mention.open || submitReply()" @keydown.escape="replyTo=null" @blur="setTimeout(() => mention.open = false, 150)">
                                        <div x-show="mention.open && mention.field === 'replyText'" x-cloak class="absolute left-0 right-0 mt-1 rounded-xl border shadow-lg overflow-hidden text-left text-sm z-20" style="background:var(--c-card);border-color:var(--c-border)">
                                            <template x-for="(it, i) in mention.items" :key="it.word">
                                                <button type="button" class="w-full flex items-center gap-2 px-3 py-2 text-left hover:bg-hover" :class="i === mention.idx ? 'bg-primary/10' : ''" @mousedown.prevent="pickMention(it)">
                                                    <img x-show="it.avatar" :src="it.avatar" class="avatar avatar-sm" alt=""><span class="font-semibold" x-text="it.label"></span><span class="text-xs text-muted" x-text="it.hint"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                    <button class="btn-primary text-xs px-3" :disabled="sending" @click="submitReply()">{{ __('Envoyer') }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
            <button x-show="page < last" x-cloak class="text-sm font-semibold text-muted hover:underline mb-3" @click="load(true)">{{ __('Afficher plus de commentaires') }}</button>

            {{-- Nouveau commentaire --}}
            @auth
            <div x-show="canComment" class="flex gap-2 items-start mb-3">
                <img src="{{ auth()->user()->avatar_url }}" class="avatar avatar-sm flex-shrink-0 mt-0.5" alt="">
                <div class="flex-1 relative">
                    <input type="text" data-comment-input x-model="text" maxlength="8000" placeholder="Écrire un commentaire… (@ pour mentionner)" class="input pr-16 text-sm" style="border-radius:var(--r-full)" @input="detectMention($el, 'text')" @keydown="mentionKey($event)" @keydown.enter.prevent="mention.open || submit()" @blur="setTimeout(() => mention.open = false, 150)" data-comment-input>
                    <div x-show="mention.open && mention.field === 'text'" x-cloak class="absolute left-0 right-0 mt-1 rounded-xl border shadow-lg overflow-hidden text-left text-sm z-20" style="background:var(--c-card);border-color:var(--c-border)">
                        <template x-for="(it, i) in mention.items" :key="it.word">
                            <button type="button" class="w-full flex items-center gap-2 px-3 py-2 text-left hover:bg-hover" :class="i === mention.idx ? 'bg-primary/10' : ''" @mousedown.prevent="pickMention(it)">
                                <img x-show="it.avatar" :src="it.avatar" class="avatar avatar-sm" alt=""><span class="font-semibold" x-text="it.label"></span><span class="text-xs text-muted" x-text="it.hint"></span>
                            </button>
                        </template>
                    </div>
                    <button class="absolute right-3 top-1/2 -translate-y-1/2 text-primary font-semibold text-sm disabled:opacity-40" :disabled="!text.trim() || sending" @click="submit()">{{ __('Envoyer') }}</button>
                </div>
            </div>
            <p x-show="!canComment && loaded" x-cloak class="text-xs text-muted text-center pb-3">{{ __('Vous ne pouvez pas commenter cette publication.') }}</p>
            @endauth
        </div>
        @endif
    </div>

    {{-- Modale de modification --}}
    @if($isMine)
    <div x-show="editOpen" x-cloak class="modal-backdrop" @click.self="editOpen=false" @keydown.escape.window="editOpen=false">
        <div class="modal p-5 max-w-lg w-full">
            <h3 class="font-bold text-lg mb-3 flex items-center gap-2"><x-icon name="pencil" class="w-5 h-5" /> {{ __('Modifier la publication') }}</h3>
            <textarea x-model="content" rows="5" maxlength="63206" class="input w-full text-sm" placeholder="{{ __('Que voulez-vous dire ?') }}"></textarea>

            <template x-if="canChangePrivacy">
                <div class="mt-3">
                    <label class="text-sm font-semibold block mb-1">{{ __('Qui peut voir cette publication ?') }}</label>
                    <select x-model="privacy" class="input text-sm w-full" @change="if(privacy==='custom' && myLists===null) openEdit()">
                        <option value="public">{{ __('Public') }}</option>
                        <option value="friends">{{ __('Amis') }}</option>
                        <option value="custom">{{ __('Personnalisé (listes d\'amis)') }}</option>
                        <option value="only_me">{{ __('Moi uniquement') }}</option>
                    </select>
                    <div x-show="privacy==='custom'" x-cloak class="mt-2 border rounded-lg p-3 text-sm">
                        <template x-if="myLists && myLists.length">
                            <div class="grid sm:grid-cols-2 gap-3">
                                <div>
                                    <p class="font-semibold mb-1">{{ __('Partager avec') }}</p>
                                    <template x-for="l in myLists" :key="'i'+l.id"><label class="flex items-center gap-2 py-0.5"><input type="checkbox" :checked="selLists.includes(l.id)" @change="toggleIn(selLists, l.id)"><span x-text="l.name + ' (' + l.members_count + ')'"></span></label></template>
                                </div>
                                <div>
                                    <p class="font-semibold mb-1">{{ __('Sauf') }}</p>
                                    <template x-for="l in myLists" :key="'e'+l.id"><label class="flex items-center gap-2 py-0.5"><input type="checkbox" :checked="selExcept.includes(l.id)" @change="toggleIn(selExcept, l.id)"><span x-text="l.name"></span></label></template>
                                </div>
                            </div>
                        </template>
                        <p x-show="myLists && !myLists.length" class="text-muted">{{ __('Vous n\'avez pas encore de liste.') }} <a href="/friends/lists" class="text-primary hover:underline">{{ __('Créer une liste d\'amis') }}</a></p>
                    </div>
                </div>
            </template>

            <div class="mt-3 space-y-1 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" x-model="commentsDisabled"> {{ __('Désactiver les commentaires') }}</label>
                <label class="flex items-center gap-2"><input type="checkbox" x-model="reactionsDisabled"> {{ __('Désactiver les réactions') }}</label>
                @if($mCount > 0)
                <label class="flex items-center gap-2"><input type="checkbox" x-model="allowDownload"> {{ __('Autoriser le téléchargement de mes fichiers (photo, vidéo, audio)') }}</label>
                @endif
            </div>

            <div class="flex justify-end gap-2 mt-4">
                <button class="btn-ghost" @click="editOpen=false">{{ __('Annuler') }}</button>
                <button class="btn-primary" :disabled="saving" @click="saveEdit()">{{ __('Enregistrer') }}</button>
            </div>
        </div>
    </div>
    @endif

    {{-- Modale de partage --}}
    @if($canShare)
    <div x-show="shareOpen" x-cloak class="modal-backdrop" @click.self="shareOpen=false" @keydown.escape.window="shareOpen=false">
        <div class="modal p-5 max-w-md w-full">
            <h3 class="font-bold text-lg mb-3">{{ __('Partager sur mon profil') }}</h3>
            <textarea x-model="shareText" rows="3" maxlength="5000" class="input w-full text-sm" placeholder="{{ __('Ajoutez un commentaire (facultatif)') }}"></textarea>
            <label class="text-sm font-semibold block mt-3 mb-1">{{ __('Visibilité') }}</label>
            <select x-model="sharePrivacy" class="input text-sm w-full">
                <option value="public">{{ __('Public') }}</option>
                <option value="friends">{{ __('Amis') }}</option>
                <option value="only_me">{{ __('Moi uniquement') }}</option>
            </select>
            <div class="flex justify-end gap-2 mt-4">
                <button class="btn-ghost" @click="shareOpen=false">{{ __('Annuler') }}</button>
                <button class="btn-primary" :disabled="saving" @click="share()">{{ __('Partager') }}</button>
            </div>
        </div>
    </div>
    @endif

</article>
