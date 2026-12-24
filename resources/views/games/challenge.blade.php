@extends('layouts.app')
@section('title','Défi d\'échecs')
@section('content')
@php $st = $challenge->effectiveStatus(); $moi = !$isOpponent; $autre = $moi ? $challenge->opponent : $challenge->challenger; @endphp
<div class="max-w-md mx-auto px-4 py-6">
    <a href="{{ route('games.index') }}" class="text-sm text-primary">{{ __('← Jeux') }}</a>
    <div class="card text-center mt-3 py-8" x-data="{err:''}">
        <div class="text-5xl mb-2"><x-icon name="gamepad" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
        <h1 class="text-xl font-bold mb-1">{{ $moi ? 'Défi envoyé à '.$autre->full_name : $autre->full_name.' vous défie' }}</h1>
        <p class="text-muted text-sm mb-4">{{ $challenge->label() }} par joueur · partie amicale sur Lichess</p>

        @if($st === 'pending' && $isOpponent)
            <p class="text-xs text-muted mb-3">Expire {{ $challenge->expires_at->diffForHumans() }}.</p>
            <div class="flex gap-2 justify-center">
                <button class="btn-primary px-6" @click="fetch('{{ route('games.challenges.accept', $challenge) }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(async r=>{const d=await r.json();if(r.ok&&d.url){window.open(d.url,'_blank','noopener');location.reload()}else err=d.message||'Erreur'})">{{ __('Accepter et jouer') }}</button>
                <button class="btn-ghost px-6" @click="act('{{ route('games.challenges.decline', $challenge) }}','POST').then(()=>location.reload()).catch(()=>{})">{{ __('Décliner') }}</button>
            </div>
            <p class="text-sm text-red-600 mt-2" x-text="err"></p>
        @elseif($st === 'pending')
            <p class="text-sm mb-3">En attente de la réponse de {{ $autre->first_name }}.</p>
            <a href="{{ $challenge->challenger_url }}" target="_blank" rel="noopener noreferrer" class="btn-primary">{{ __('Ouvrir ma partie (blancs)') }}</a>
        @elseif($st === 'accepted')
            <p class="text-sm mb-3 text-green-700">{{ __('Défi accepté.') }}</p>
            <a href="{{ $isOpponent ? $challenge->opponent_url : $challenge->challenger_url }}" target="_blank" rel="noopener noreferrer" class="btn-primary">{{ __('Ouvrir la partie sur Lichess') }}</a>
        @elseif($st === 'declined')
            <p class="text-sm text-red-700">{{ __('Défi décliné.') }}</p>
        @else
            <p class="text-sm text-muted">{{ __('Ce défi a expiré.') }}</p>
        @endif
    </div>
</div>
@endsection
