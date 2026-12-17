{{-- Composant Post Card Ultra-complet --}}
@props(['post', 'compact' => false])

@php
$user      = $post['user']      ?? $post->user ?? null;
$media     = $post['media']     ?? $post->media ?? collect();
$poll      = $post['poll']      ?? $post->poll ?? null;
$myRxn     = $post['my_reaction']     ?? $post->my_reaction ?? null;
$rxnCount  = $post['reactions_count'] ?? $post->reactions_count ?? 0;
$cmtCount  = $post['comments_count']  ?? $post->comments_count ?? 0;
$shCount   = $post['shares_count']    ?? $post->shares_count ?? 0;
$postId    = $post['id'] ?? $post->id;
$postType  = $post['type'] ?? $post->type ?? 'text';
$content   = $post['content'] ?? $post->content ?? '';
$isPinned  = $post['is_pinned'] ?? $post->is_pinned ?? false;
$isShared  = !empty($post['shared_post'] ?? $post->shared_post ?? null);
$sharedPost= $post['shared_post'] ?? $post->shared_post ?? null;
$feeling   = $post['feeling'] ?? $post->feeling ?? null;
$feelingEmoji = $post['feeling_emoji'] ?? $post->feeling_emoji ?? null;
$location  = $post['location_name'] ?? $post->location_name ?? null;
$bgColor   = $post['background_color'] ?? $post->background_color ?? null;
$mediaArr  = is_array($media) ? $media : (is_object($media) ? $media->toArray() : []);
$mCount    = count($mediaArr);
$isSponsored = $post['is_sponsored'] ?? $post->is_sponsored ?? false;
@endphp

<article class="post-card mb-3" id="post-{{ $postId }}"
         x-data="{ showComments: false, showShareMenu: false, reportOpen: false }"
         itemscope itemtype="https://schema.org/SocialMediaPosting">

    {{-- Badge épinglé / sponsorisé --}}
    @if($isPinned)
    <div class="flex items-center gap-1.5 px-4 pt-3 pb-0 text-xs text-muted font-semibold">
        📌 Publication épinglée
    </div>
    @endif
    @if($isSponsored)
    <div class="flex items-center gap-1.5 px-4 pt-3 pb-0 text-xs text-muted font-semibold">
        <span class="ad-label">Sponsorisé</span>
    </div>
    @endif

    {{-- Header --}}
    <div class="post-header flex items-start gap-3">
        @if($user)
        <div class="relative">
            <a href="/{{ $user['username'] ?? $user->username ?? $user['id'] ?? $user->id }}">
                <img src="{{ $user['avatar_url'] ?? $user->avatar_url ?? '/images/default-avatar.svg' }}"
                     alt="{{ $user['full_name'] ?? $user->full_name ?? '' }}"
                     class="avatar avatar-lg"
                     itemprop="image">
            </a>
            @if($user['is_online'] ?? $user->is_online ?? false)
            <div class="online-dot"></div>
            @endif
        </div>
        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-1 flex-wrap">
                <a href="/{{ $user['username'] ?? $user->username ?? $user['id'] ?? $user->id }}"
                   class="font-bold hover:underline" itemprop="author">
                    {{ $user['full_name'] ?? $user->full_name ?? '' }}
                </a>
                @if($user['is_verified'] ?? $user->is_verified ?? false)
                <span class="verified-icon text-[10px]" title="Compte vérifié">✓</span>
                @endif
                @if($feeling)
                <span class="text-sm text-muted">se sent <span class="font-medium">{{ $feelingEmoji }} {{ $feeling }}</span></span>
                @endif
                @if($location)
                <span class="text-sm text-muted">📍 {{ $location }}</span>
                @endif
            </div>
            <div class="flex items-center gap-1.5 text-xs text-muted">
                <time itemprop="datePublished">
                    @php $createdAt = is_array($post) ? ($post['created_at'] ?? null) : ($post->created_at ?? null); @endphp
                    {{ is_string($createdAt) ? $createdAt : ($createdAt?->diffForHumans() ?? '') }}
                </time>
                <span>·</span>
                @php $privacy = $post['privacy'] ?? $post->privacy ?? 'friends'; @endphp
                <span>{{ $privacy === 'public' ? '🌍' : ($privacy === 'friends' ? '👥' : '🔒') }}</span>
            </div>
        </div>
        @endif

        {{-- Menu options ••• --}}
        <div class="relative" x-data="{open:false}" @click.outside="open=false">
            <button @click="open=!open" class="btn btn-icon btn-ghost" aria-label="Options">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                    <circle cx="12" cy="5"  r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="19" r="1.5"/>
                </svg>
            </button>
            <div x-show="open" x-cloak class="dropdown-menu" style="min-width:13rem">
                @auth
                @if(($user['id'] ?? $user->id ?? 0) === auth()->id())
                <button onclick="document.getElementById('post-{{ $postId }}').classList.add('opacity-50');fetch('/posts/{{ $postId }}',{method:'DELETE',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>document.getElementById('post-{{ $postId }}').remove())" class="dropdown-item danger">🗑️ Supprimer</button>
                <button class="dropdown-item">✏️ Modifier</button>
                <button onclick="const b=prompt('Budget du boost en XOF (min. {{ config('monetization.ads.min_budget') }}), retenu sur votre portefeuille :','{{ config('monetization.ads.min_budget') }}');if(!b)return;const d=prompt('Durée en jours (1 à 30) :','7');if(!d)return;fetch('/posts/{{ $postId }}/boost',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({budget:parseFloat(b),duration_days:parseInt(d)})}).then(async r=>{const j=await r.json();window.toast(r.ok?'Boost soumis à validation':(j.message||'Erreur'),r.ok?'success':'error')})" class="dropdown-item">🚀 Booster</button>
                @if($isPinned)
                <button onclick="fetch('/posts/{{ $postId }}/unpin',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="dropdown-item">📌 Désépingler</button>
                @else
                <button onclick="fetch('/posts/{{ $postId }}/pin',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="dropdown-item">📌 Épingler</button>
                @endif
                @else
                <button onclick="fetch('/posts/{{ $postId }}/save',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>window.toast('Sauvegardé !','success'))" class="dropdown-item">🔖 Sauvegarder</button>
                <button onclick="fetch('/posts/{{ $postId }}/hide',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>document.getElementById('post-{{ $postId }}').remove())" class="dropdown-item">🚫 Masquer</button>
                <button @click="reportOpen=true;open=false" class="dropdown-item danger">🚩 Signaler</button>
                @endif
                <div class="dropdown-divider"></div>
                <button onclick="navigator.clipboard?.writeText('{{ url('/posts/'.$postId) }}').then(()=>window.toast('Lien copié !','success'))" class="dropdown-item">🔗 Copier le lien</button>
                @endauth
            </div>
        </div>
    </div>

    {{-- Contenu texte --}}
    @if($content)
    <div class="post-body mt-2" itemprop="text">
        @if($bgColor)
        <div class="rounded-xl p-6 text-center font-bold text-lg" style="background:{{ $bgColor }};color:white;min-height:8rem;display:flex;align-items:center;justify-content:center">
            {{ $content }}
        </div>
        @else
        <p class="text-sm leading-relaxed {{ $compact && strlen($content) > 280 ? 'truncate-3' : '' }}">
            {!! nl2br(e($content)) !!}
        </p>
        @if($compact && strlen($content) > 280)
        <a href="/posts/{{ $postId }}" class="text-sm font-semibold text-primary hover:underline">Voir plus</a>
        @endif
        @endif
    </div>
    @endif

    {{-- Médias --}}
    @if($mCount > 0)
    <div class="post-media {{ $mCount === 1 ? 'photo-grid-1' : ($mCount === 2 ? 'photo-grid-2' : ($mCount === 3 ? 'photo-grid-3' : 'photo-grid-n')) }}"
         data-count="+{{ max(0,$mCount-4) }}">
        @foreach(array_slice($mediaArr, 0, $mCount > 4 ? 4 : $mCount) as $i => $media)
        @php
            $isVideo  = ($media['type'] ?? $media->type ?? '') === 'video';
            $url      = $media['url'] ?? $media->url ?? asset('images/placeholder.svg');
            $thumb    = $media['thumbnail_url'] ?? $media->thumbnail_url ?? $url;
        @endphp
        <div class="{{ $mCount === 1 ? '' : 'aspect-1-1' }} overflow-hidden {{ $mCount > 1 ? 'rounded-lg' : '' }} relative">
            @if($isVideo)
            <div class="video-wrapper w-full h-full">
                <video src="{{ $url }}" poster="{{ $thumb }}" class="w-full h-full object-cover" preload="metadata"></video>
                <div class="video-overlay">
                    <div class="video-play-btn">
                        <svg class="w-7 h-7 ml-1" fill="currentColor" viewBox="0 0 24 24"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                    </div>
                </div>
            </div>
            @else
            <img src="{{ $url }}" alt="Media {{ $i+1 }}"
                 class="w-full h-full object-cover cursor-pointer hover:opacity-95 transition"
                 loading="lazy"
                 onclick="window.open('{{ $url }}','_blank')">
            @endif
        </div>
        @endforeach
    </div>
    @endif

    {{-- Publication partagée --}}
    @if($isShared && $sharedPost)
    <div class="mx-4 my-2 border rounded-xl overflow-hidden" style="border-color:var(--c-border)">
        <div class="p-3 bg-surface">
            @if(($sharedPost['user'] ?? $sharedPost->user ?? null))
            @php $su = $sharedPost['user'] ?? $sharedPost->user; @endphp
            <div class="flex items-center gap-2 mb-2">
                <img src="{{ $su['avatar_url'] ?? $su->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-sm">
                <span class="font-semibold text-sm">{{ $su['full_name'] ?? $su->full_name ?? '' }}</span>
            </div>
            @endif
            <p class="text-sm text-muted line-clamp-3">{{ $sharedPost['content'] ?? $sharedPost->content ?? '' }}</p>
        </div>
    </div>
    @endif

    {{-- Sondage --}}
    @if($poll)
    @php $pollArr = is_array($poll) ? $poll : $poll->toArray(); @endphp
    <div class="post-body mt-2" x-data="pollVote({{ $pollArr['id'] ?? 0 }}, {{ json_encode($pollArr['options'] ?? []) }}, {{ json_encode($pollArr['my_vote'] ?? null) }})">
        <p class="font-semibold text-sm mb-3">{{ $pollArr['question'] ?? '' }}</p>
        <div class="space-y-2">
            <template x-for="opt in options" :key="opt.id">
                <button @click="vote(opt.id)"
                        :disabled="!!voted || loading"
                        class="poll-option w-full text-left">
                    <div class="poll-fill" :style="{width: voted ? pct(opt)+'%' : '0%'}"></div>
                    <div class="poll-text">
                        <span class="flex items-center gap-2">
                            <span x-show="voted===opt.id" class="text-primary">✓</span>
                            <span x-text="opt.text"></span>
                        </span>
                        <span x-show="!!voted" class="font-bold text-xs" x-text="pct(opt)+'%'"></span>
                    </div>
                </button>
            </template>
        </div>
        <p class="text-xs text-muted mt-2" x-text="totalVotes+' vote'+(totalVotes>1?'s':'')"></p>
    </div>
    @endif

    {{-- Stats réactions/commentaires/partages --}}
    @if($rxnCount > 0 || $cmtCount > 0 || $shCount > 0)
    <div class="post-stats px-4 py-1">
        <span x-data class="text-sm text-muted">
            @if($rxnCount > 0)<span class="hover:underline cursor-pointer">👍❤️ {{ $rxnCount }}</span>@endif
        </span>
        <div class="flex gap-4 text-sm text-muted">
            @if($cmtCount > 0)<button @click="showComments=!showComments" class="hover:underline">{{ $cmtCount }} commentaire{{ $cmtCount > 1 ? 's' : '' }}</button>@endif
            @if($shCount > 0)<span>{{ $shCount }} partage{{ $shCount > 1 ? 's' : '' }}</span>@endif
        </div>
    </div>
    @endif

    {{-- Actions --}}
    <div class="post-footer">
        <div class="post-actions">
            {{-- Réaction --}}
            <div class="flex-1" x-data="reactions({{ $postId }}, '{{ $myRxn }}', {{ $rxnCount }})" @mouseleave="showBar=false">
                <div class="relative">
                    <button class="post-action-btn w-full"
                            :class="myReaction ? 'text-primary font-semibold' : ''"
                            @mouseenter="showBar=true"
                            @click="quickReact()">
                        <span x-text="activeEmoji">👍</span>
                        <span x-text="activeLabel">J'aime</span>
                    </button>
                    <div x-show="showBar" x-cloak class="reactions-bar" @mouseenter="showBar=true" @mouseleave="showBar=false" style="bottom:calc(100% + 6px);top:auto;left:0;right:auto">
                        <template x-for="e in emojis" :key="e.type">
                            <div class="relative group" @click.stop="react(e.type)">
                                <span class="reaction-emoji" :class="myReaction===e.type?'ring-2 ring-primary rounded-full':''"><span x-text="e.emoji"></span></span>
                                <span class="absolute bottom-full left-1/2 -translate-x-1/2 mb-1 bg-ink text-card text-[10px] font-semibold px-1.5 py-0.5 rounded-md opacity-0 group-hover:opacity-100 whitespace-nowrap pointer-events-none" x-text="e.label"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            {{-- Commentaire --}}
            <button class="post-action-btn flex-1" @click="showComments=!showComments">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                </svg>
                Commenter
            </button>

            {{-- Partager --}}
            <div class="relative flex-1" @click.outside="showShareMenu=false">
                <button class="post-action-btn w-full" @click="showShareMenu=!showShareMenu">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/>
                    </svg>
                    Partager
                </button>
                <div x-show="showShareMenu" x-cloak class="dropdown-menu" style="bottom:calc(100% + 6px);top:auto;left:50%;transform:translateX(-50%)">
                    <button onclick="fetch('/posts/{{ $postId }}/share',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({privacy:'friends'})}).then(()=>window.toast('Partagé !','success'))" class="dropdown-item">👤 Partager sur votre profil</button>
                    <button onclick="navigator.share?navigator.share({url:'{{ url('/posts/'.$postId) }}',title:'{{ addslashes(Str::limit($content,60)) }}'}).catch(()=>{}):(navigator.clipboard?.writeText('{{ url('/posts/'.$postId) }}').then(()=>window.toast('Lien copié !','success')))" class="dropdown-item">🔗 Copier le lien</button>
                </div>
            </div>
        </div>

        {{-- Zone de commentaires --}}
        <div x-show="showComments" x-cloak x-collapse class="pt-3 border-t" style="border-color:var(--c-border)">
            @auth
            <div class="flex gap-2 items-start mb-3">
                <img src="{{ auth()->user()->avatar_url }}" class="avatar avatar-sm flex-shrink-0 mt-0.5">
                <div class="flex-1 relative">
                    <input type="text"
                           placeholder="Écrire un commentaire…"
                           class="input pr-10 text-sm"
                           @keydown.enter="if($event.target.value.trim()){fetch('/posts/{{ $postId }}/comments',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({content:$event.target.value})}).then(r=>r.json()).then(d=>{$event.target.value='';window.toast('Commentaire ajouté','success')})}"
                           style="border-radius:var(--r-full)">
                    <button class="absolute right-3 top-1/2 -translate-y-1/2 text-muted hover:text-primary transition text-sm">😊</button>
                </div>
            </div>
            @endauth
        </div>
    </div>

    {{-- Modal signalement --}}
    <div x-show="reportOpen" x-cloak class="modal-backdrop" @click.self="reportOpen=false">
        <div class="modal modal-sm p-5">
            <h3 class="font-bold text-lg mb-3">🚩 Signaler cette publication</h3>
            <div class="space-y-2">
                @foreach(['spam'=>'Spam ou contenu indésirable','nudity'=>'Nudité ou activité sexuelle','violence'=>'Violence ou automutilation','hate_speech'=>'Discours haineux','false_information'=>'Fausses informations','scam'=>'Arnaque ou fraude','harassment'=>'Harcèlement','other'=>'Autre raison'] as $k=>$v)
                <button onclick="fetch('/reports',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({reportable_type:'App\\\\Models\\\\Post',reportable_id:{{ $postId }},reason:'{{ $k }}'})}).then(()=>{window.toast('Merci pour votre signalement','success');reportOpen=false})"
                        class="w-full text-left p-2.5 rounded-lg hover:bg-hover transition text-sm">{{ $v }}</button>
                @endforeach
            </div>
            <button @click="reportOpen=false" class="btn btn-ghost btn-full mt-3">Annuler</button>
        </div>
    </div>

</article>
