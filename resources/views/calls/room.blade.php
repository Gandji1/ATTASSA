@extends('layouts.app')
@section('title', __('Appel'))
{{-- Pendant un appel, rien ne doit recouvrir les boutons micro / raccrocher / caméra --}}
@section('no_bottom_nav', '1')
@section('plein_ecran', '1')
@push('head')<style>.js-invite-bas,[data-economie-prompt]{display:none!important}</style>@endpush
@php
    $conv = $isRoom ? null : $call->conversation;
    $duo = $conv?->type === 'private';
    $autre = $duo ? $conv->participants()->where('users.id', '!=', auth()->id())->first() : null;
    $titre = $autre?->full_name ?? $conv?->name ?? __('Appel');
    $photo = $autre?->avatar_url ?? $conv?->avatar_url ?? '/images/default-avatar.svg';
    $reglages = [
        'id' => $call->id, 'type' => $call->type, 'duo' => $duo,
        'caller' => ! $isRoom && $call->initiator_id === auth()->id(),
        'direct' => (bool) config('services.livekit.direct', true),
        'stun' => array_values(array_filter((array) config('services.livekit.stun', []))),
        'conversation' => $call->conversation_id,
        'retour' => $call->conversation_id ? route('messages.show', $call->conversation_id) : null,
        'titre' => $titre, 'photo' => $photo,
    ];
@endphp
@section('content')
<div x-data="callRoom({ ...@js($reglages), roomToken: @js($roomToken), initiator: @js(! $isRoom && $call->initiator_id === auth()->id() && $call->status === 'ringing'), answer: @js($repondre ?? false) })">
    @include('calls._ecran', ['duo' => $duo, 'retour' => $reglages['retour'] ?? '/', 'rappel' => (bool) $call->conversation_id])
</div>
@endsection
