@props([
    'user',                 // la personne concernée
    'following' => false,   // je suis déjà abonné
    'followsMe' => false,   // cette personne est abonnée à moi
    'friends'   => null,    // amis (abonnement réciproque noué) ; déduit si non précisé
    'small'     => false,
])
@php
    $amis   = $friends === null ? ($following && $followsMe) : $friends;
    $libelle = $following ? ($amis ? __('Amis') : __('Abonné(e)')) : ($followsMe ? __('Suivre en retour') : "S'abonner");
@endphp
{{-- Bouton unique du réseau : S'abonner / Abonné(e) / Suivre en retour / Amis.
     Il n'y a plus de demande d'ami : deux abonnements croisés font une amitié. --}}
<button type="button"
    x-data="followButton({{ $user->id }}, {{ $following ? 'true' : 'false' }}, {{ $followsMe ? 'true' : 'false' }}, {{ $amis ? 'true' : 'false' }})"
    @click="toggle()" :disabled="busy"
    :class="suivi ? 'btn-ghost' : 'btn-primary'"
    class="{{ $small ? 'text-xs py-1 px-2' : '' }} whitespace-nowrap"
    :aria-label="label"
    x-text="label">{{ $libelle }}</button>
