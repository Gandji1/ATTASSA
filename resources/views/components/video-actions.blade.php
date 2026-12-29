{{-- Vidéos créées à partir d'une vidéo ou d'un audio, et bouton pour créer à son tour (duo, collage, utiliser le son).
     « overlay » : posé sur la vidéo, en bas à droite (il s'efface tant qu'un doigt touche la vidéo) ; « row » : ligne sous les audios. --}}
@props(['va', 'post', 'variant' => 'row'])
@php
    $sur = $variant === 'overlay';
    $u = data_get($post, 'user');
    $avatar = data_get($u, 'avatar_url') ?? data_get($u, 'avatar') ?? '/images/default-avatar.svg';
    $creees = $va['nombre'].' vidéo'.($va['nombre'] > 1 ? 's' : '').' créée'.($va['nombre'] > 1 ? 's' : '').' à partir de celle-ci';
    [$titre, $detail] = $va['audio']
        ? [__('Créer avec cet audio'), __('Créer avec cet audio : duo, collage, son')]
        : ($va['reel'] ? [__('Créer avec ce reel'), __('Créer avec ce reel : duo, collage, son')] : [__('Créer avec cette vidéo'), __('Créer avec cette vidéo : duo, collage, son')]);
    $libelles = [
        'duet'   => [__('Duo'), $va['audio'] ? __('Votre vidéo à côté de cet audio') : __('Votre vidéo à côté de celle-ci')],
        'stitch' => [__('Collage'), $va['audio'] ? __('Un extrait de cet audio, puis votre vidéo') : __('Un extrait de celle-ci, puis la vôtre')],
        'sound'  => [__('Utiliser ce son'), $va['audio'] ? __('Filmez avec cet audio') : __('Filmez avec le son de cette vidéo')],
        'remix'  => [__('Remixer'), __('Votre vidéo, créditée à l\'auteur')],
    ];
@endphp
@if($va['choix'] || ($va['nombre'] > 0 && $va['creations']))
<div @class(['video-rail' => $sur, 'px-4 py-2 flex items-center gap-2 text-sm' => ! $sur]) data-video-creations @if($sur) data-video-rail @endif x-data="{ cm:false, prep:false }">
    @if($va['nombre'] > 0 && $va['creations'])
    <a href="{{ $va['creations'] }}" class="{{ $sur ? 'video-rail-item' : 'inline-flex items-center gap-2 rounded-full pr-3 hover:bg-hover transition' }}" data-creations-link title="{{ $creees }}" aria-label="{{ $creees }}">
        <img src="{{ $avatar }}" alt="{{ data_get($u, 'full_name') ?? data_get($u, 'name') }}" class="{{ $sur ? 'w-11 h-11' : 'w-7 h-7' }} rounded-full object-cover ring-2 ring-white dark:ring-gray-800" loading="lazy">
        <span class="{{ $sur ? 'video-rail-compte' : 'font-semibold text-primary' }}">{{ $va['nombre'] }}</span>
    </a>
    @endif
    @if($va['choix'])
    @if($va['audio'] && ! $sur)<span class="text-xs text-muted ml-auto" x-show="prep" x-cloak role="status">{{ __('Préparation de l\'audio…') }}</span>@endif
    <div class="relative {{ $sur ? '' : 'ml-auto' }}">
        <button type="button" data-create-from-video @if($va['reel']) data-create-from-reel @endif
                class="{{ $sur ? 'video-rail-btn' : ($va['audio'] ? 'h-9 px-3 gap-2 text-sm font-semibold' : 'w-9 h-9').' rounded-full bg-primary/10 text-primary flex items-center justify-center hover:bg-primary/20 transition' }}"
                @click.stop.prevent="cm=!cm" @keydown.escape.window="cm=false" aria-haspopup="true" :aria-expanded="cm" title="{{ $titre }}" aria-label="{{ $detail }}">
            <x-icon name="swoosh" class="w-5 h-5" />@if($va['audio'] && ! $sur)<span>{{ __('Créer une vidéo') }}</span>@endif
        </button>
        {{-- Feuille en bas d'écran : elle n'est jamais coupée par le cadre de la vidéo --}}
        <template x-teleport="body">
            <div x-show="cm" x-cloak class="video-feuille-fond" @click.self="cm=false">
                <div class="video-feuille" role="menu">
                    <p class="px-4 pt-3 pb-1 text-xs font-bold text-muted uppercase">{{ $titre }}</p>
                    @foreach($va['choix'] as $mode => $url)
                    <a role="menuitem" style="color:inherit" href="{{ $url }}" @click="prep=true; cm=false" class="block px-4 py-3 hover:bg-hover"><b>{{ $libelles[$mode][0] }}</b><br><span class="text-xs text-muted">{{ $libelles[$mode][1] }}</span></a>
                    @endforeach
                    <button type="button" class="block w-full px-4 py-3 text-center text-sm font-semibold border-t" style="border-color:var(--c-border)" @click="cm=false">{{ __('Annuler') }}</button>
                </div>
            </div>
        </template>
    </div>
    @endif
</div>
@endif
