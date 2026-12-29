{{-- Vidéo dérivée (duo, collage, son) : la vidéo principale en petit carré, qui mène à toutes les vidéos créées à partir d'elle. --}}
@props(['original'])
<a href="{{ $original['url'] }}" class="video-original" data-video-original title="{{ __('Vidéo d\'origine de') }} {{ $original['nom'] }}" aria-label="{{ __('Vidéo d\'origine de') }} {{ $original['nom'] }}">
    @if($original['image'])<img src="{{ $original['image'] }}" alt="" loading="lazy">@else<video src="{{ $original['video'] }}#t=0.5" preload="metadata" muted playsinline></video>@endif
    <span>{{ __('Original') }}</span>
</a>
