@extends('layouts.app')
@section('title', $profile->full_name.' - Amis')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    @include('profile._mini')
    <h2 class="text-xl font-bold mb-4">Amis de {{ $profile->first_name }} ({{ $friends->count() }})</h2>
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
        @forelse($friends as $friend)
        <a href="{{ $friend->profile_url }}" class="card text-center hover:shadow-card-hover transition block p-3">
            <img src="{{ $friend->avatar_url }}" class="avatar avatar-xl mx-auto mb-2">
            <p class="font-semibold text-sm truncate">{{ $friend->full_name }}</p>
            @if($friend->mutual_count ?? false)<p class="text-xs text-muted">{{ $friend->mutual_count }} amis communs</p>@endif
        </a>
        @empty
        <x-empty span="col-span-4" icon="👥" :title="__('Aucun ami à afficher')" />
        @endforelse
    </div>
</div>
@endsection
