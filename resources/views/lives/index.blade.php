@extends('layouts.app')
@section('title','Lives')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold">🔴 Lives en direct</h1>
            <p class="text-sm text-muted">Rejoignez un direct, envoyez des cœurs, offrez des cadeaux. Glissez vers le haut pour passer au suivant.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('lives.stats') }}" class="btn btn-ghost">Mes statistiques</a>
            <a href="{{ route('lives.create') }}" class="btn btn-primary">🔴 Passer en direct</a>
        </div>
    </div>

    @if($scheduled->count())
    <div class="card card-body mb-5">
        <div class="font-semibold mb-2">📅 Vos lives programmés</div>
        @foreach($scheduled as $s)
        <div class="flex items-center gap-3 py-1 text-sm">
            <span class="flex-1 truncate">{{ $s->title ?: 'Live sans titre' }} · {{ $s->scheduled_at?->format('d/m à H:i') }}</span>
            <a href="{{ route('lives.show', $s) }}" class="btn btn-primary btn-sm">Ouvrir</a>
        </div>
        @endforeach
    </div>
    @endif

    @if($lives->count())
    <div class="lv-grid">
        @foreach($lives as $live)
        <a href="{{ route('lives.show', $live) }}" class="lv-card-grid" @if($live->thumbnail_url) style="background-image:url('{{ $live->thumbnail_url }}')" @else style="background-image:linear-gradient(160deg,#3b0764,#be123c)" @endif>
            <span class="live-badge">● EN DIRECT</span>
            <span class="lv-card-count">👁 {{ number_format(max($live->watching_count, 0)) }}</span>
            @unless($live->thumbnail_url)<img src="{{ $live->user->avatar_url }}" class="lv-card-avatar" alt="">@endunless
            @if($amis->contains($live->user_id))<span class="lv-card-friend">AMI</span>@endif
            <div class="lv-card-info">
                <b>{{ $live->title ?: 'Live de '.$live->user->first_name }}</b>
                <small>{{ $live->user->full_name }}@if($live->gifts_total > 0) · 🎁 {{ number_format($live->gifts_total, 0, ',', ' ') }}@endif</small>
            </div>
        </a>
        @endforeach
    </div>
    @else
    <div class="card card-body text-center py-14">
        <div class="text-5xl mb-3">📡</div>
        <p class="font-semibold">Aucun live en cours</p>
        <p class="text-muted text-sm mb-4">Soyez le premier à passer en direct auprès de votre communauté.</p>
        <a href="{{ route('lives.create') }}" class="btn btn-primary mx-auto">Passer en direct</a>
    </div>
    @endif
</div>
@endsection
