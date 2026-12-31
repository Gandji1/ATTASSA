{{-- Lives en cours et stories : rechargés seuls, en direct, quand il y en a de nouveaux (resources/js/direct.js). --}}
@php
    $signatureBarre = md5(json_encode([
        ($livesNow ?? collect())->map(fn ($l) => $l->id)->all(),
        collect($stories)->map(fn ($g) => [data_get($g, 'user.id'), data_get($g, 'latest_story.id'), (bool) data_get($g, 'has_unseen'), count((array) data_get($g, 'stories', []))])->all(),
    ]));
@endphp
<div data-direct="barre" data-direct-url="{{ route('feed.barre') }}" data-direct-quand="story,live" data-signature="{{ $signatureBarre }}">
    {{-- Lives en cours : repérables d'un coup d'œil, avant les stories --}}
    @if(($livesNow ?? collect())->count())
    <section class="feed-lives mb-4" aria-label="{{ __('En direct') }}" data-feed-lives>
        <div class="feed-lives-track">
            @foreach($livesNow as $lv)
            <a href="{{ route('lives.show', $lv) }}" class="feed-live" @if($lv->user_id !== auth()->id()) data-live-preview="{{ $lv->id }}" @endif @if($lv->thumbnail_url) style="background-image:url('{{ $lv->thumbnail_url }}')" @endif>
                <span class="live-badge">{{ __('● EN DIRECT') }}</span>
                <span class="feed-live-meta"><img src="{{ $lv->user->avatar_url }}" alt=""><b>{{ $lv->user->first_name }}</b><small><x-icon name="eye" class="inline-block w-[1em] h-[1em]" /> {{ number_format(max($lv->watching_count, 0)) }}</small></span>
            </a>
            @endforeach
        </div>
    </section>
    @endif

    {{-- Stories : cartes arrondies, photo ou vidéo en fond, avatar rond cerclé de dégradé --}}
    <section class="story-strip mb-4" aria-label="{{ __('Stories') }}">
        <div class="story-strip-track">
            {{-- Créer ma story --}}
            <a href="{{ route('stories.create') }}" class="story-card story-card-create" aria-label="{{ __('Créer une story') }}">
                <span class="story-create-photo" style="background-image:url('{{ auth()->user()->avatar_url }}')"></span>
                <span class="story-create-body">
                    <span class="story-create-plus" aria-hidden="true">+</span>
                    <span class="story-name">{{ __('Créer une story') }}</span>
                </span>
            </a>

            {{-- Stories des amis --}}
            @foreach($stories as $group)
            @php
                $st = $group['latest_story'];
                $type = $st['type'] ?? 'photo';
                $nom = !empty($group['is_me']) ? __('Ma story') : ($group['user']['first_name'] ?? '');
            @endphp
            <button type="button" class="story-card {{ $group['has_unseen'] ? '' : 'is-seen' }}" aria-label="Story de {{ $nom }}"
                    @click="$dispatch('open-story',{group:{{ $loop->index }},story:0})">
                @if($type === 'video' && ($st['media_url'] ?? null))
                    <video class="story-media" src="{{ $st['media_url'] }}#t=0.1" muted playsinline preload="metadata" tabindex="-1" aria-hidden="true"></video>
                    <span class="story-play" aria-hidden="true"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
                @elseif($type === 'text')
                    <span class="story-media story-text" style="background:{{ $st['background_color'] ?? 'var(--c-primary)' }};color:{{ $st['text_color'] ?? '#fff' }}">{{ \Illuminate\Support\Str::limit($st['text_content'] ?? '', 60) }}</span>
                @else
                    <img class="story-media" src="{{ $st['media_url'] ?? $group['user']['avatar_url'] ?? asset('images/default-avatar.svg') }}" alt="" loading="lazy">
                @endif
                <span class="story-shade" aria-hidden="true"></span>
                <span class="story-avatar {{ $group['has_unseen'] ? 'story-ring' : 'story-ring-seen' }}">
                    <img src="{{ $group['user']['avatar_url'] ?? asset('images/default-avatar.svg') }}" class="avatar" alt="" loading="lazy">
                </span>
                <span class="story-name">{{ $nom }}</span>
                @if(!empty($group['is_me']))
                    <span class="story-vues" data-mes-vues><x-icon name="eye" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $group['vues'] ?? 0 }}</span>
                @endif
            </button>
            @endforeach

            @if(empty($stories) || count($stories) === 0)
            <div class="story-card story-card-hint" role="note">
                <span class="story-hint-emoji" aria-hidden="true"><x-icon name="sparkles" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
                <span>{{ __('Les stories de vos amis apparaîtront ici. Elles restent 24 h.') }}</span>
            </div>
            @endif
        </div>
    </section>

    {{-- Story viewer global --}}
    <x-stories-viewer :stories="$stories"/>
</div>
