{{-- Où en est la dotation : ce qu'elle permet, et ce qu'il reste à atteindre pour la retirer --}}
@php($nb = fn ($v) => number_format((float) $v, 0, ',', ' '))
@if($suiviDotation['retirable'])
<p>{{ __('Vous avez atteint les seuils : votre dotation est retirable.') }}</p>
@else
<p>{{ __('Pour vos cadeaux, stickers et boosts.') }} {{ __('Retirable à partir de') }} {{ $nb($suiviDotation['abonnes_requis']) }} {{ __('abonnés et') }} {{ $nb($suiviDotation['minutes_requises']) }} {{ __('minutes de visionnage.') }}</p>
<p class="font-semibold mt-1">{{ __('Vous en êtes à :') }} {{ $nb($suiviDotation['abonnes']) }} / {{ $nb($suiviDotation['abonnes_requis']) }} {{ __('abonnés') }} · {{ $nb($suiviDotation['minutes']) }} / {{ $nb($suiviDotation['minutes_requises']) }} {{ __('minutes') }}</p>
@endif
