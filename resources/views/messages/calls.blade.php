@extends('layouts.app')
@section('title', __('Appels'))
@section('content')
<div class="max-w-2xl mx-auto p-3">
    <div class="flex items-center gap-2 mb-3">
        <a href="{{ route('messages.index') }}" class="wa-bouton" aria-label="{{ __('Retour aux messages') }}"><x-icon name="arrow-left" class="w-5 h-5" /></a>
        <h1 class="text-xl font-bold">{{ __('Appels') }}</h1>
    </div>
    @forelse($calls as $call)
        @php
            $conv = $call->conversation;
            $sortant = $call->initiator_id === $me->id;
            $mienne = $call->participants->firstWhere('user_id', $me->id);
            $manque = ! $sortant && ($call->status === 'missed' || $mienne?->status === 'missed');
            $autre = $conv?->type === 'private' ? $conv->participants->firstWhere('id', '!=', $me->id) : null;
            $nom = $autre?->full_name ?? $conv?->name ?? $call->initiator?->full_name;
        @endphp
        <div class="card flex items-center gap-3 p-3 mb-2">
            <img src="{{ $autre?->avatar_url ?? $conv?->avatar_url ?? asset('images/default-group.svg') }}" alt="" class="avatar avatar-md">
            <div class="flex-1 min-w-0">
                <p class="font-semibold truncate {{ $manque ? 'text-red-500' : '' }}">{{ $nom }}</p>
                <p class="text-xs text-muted">
                    {{ $sortant ? '↗ '.__('Sortant') : ($manque ? '↙ '.__('Manqué') : '↙ '.__('Entrant')) }}
                    · {{ $call->created_at->format('d/m/Y H:i') }}
                    @if($call->duration) · {{ $call->duration_formatted }}@endif
                </p>
            </div>
            @if($conv && $conv->hasActiveMember($me->id))
            <a href="{{ route('messages.show', $conv->id) }}?appel={{ $call->type === 'video' ? 'video' : 'audio' }}" class="wa-bouton" title="{{ __('Rappeler') }}" aria-label="{{ __('Rappeler') }}">
                <x-icon :name="$call->type === 'video' ? 'video' : 'phone'" class="w-5 h-5 text-primary" />
            </a>
            @endif
        </div>
    @empty
        <p class="text-center text-muted p-8">{{ __('Aucun appel pour le moment.') }}</p>
    @endforelse
    {{ $calls->links() }}
</div>
@endsection
