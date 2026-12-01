@extends('layouts.app')
@section('title', $group->name)
@section('content')
<div class="max-w-4xl mx-auto">
    {{-- Couverture --}}
    <div class="relative">
        <img src="{{ $group->cover_url }}" class="w-full h-52 object-cover rounded-b-xl">
        <div class="absolute -bottom-12 left-6">
            <img src="{{ $group->avatar_url }}" class="w-20 h-20 rounded-xl border-4 border-white shadow-lg">
        </div>
    </div>
    <div class="card rounded-t-none border-t-0 mt-0 pt-16 pb-4 px-6">
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $group->name }}</h1>
                <p class="text-sm text-muted">{{ $group->privacy === 'public' ? '🌍 Public' : '🔒 Privé' }} · {{ number_format($membersCount) }} membres</p>
            </div>
            <div class="flex gap-2">
                @if(!$member || $member->status !== 'approved')
                <button onclick="fetch('/groups/{{ $group->id }}/join',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(r=>r.json()).then(d=>this.textContent=d.status==='approved'?'✓ Rejoint':'⏳ En attente')" class="btn-primary">+ Rejoindre</button>
                @else
                <button class="btn-ghost">✓ Membre</button>
                @endif
            </div>
        </div>
        @if($group->description)<p class="text-sm text-muted mt-2">{{ $group->description }}</p>@endif
        <div class="tab-nav mt-4">
            <span class="tab-item active">Publications</span>
            <a href="#" class="tab-item">Membres</a>
            <a href="#" class="tab-item">À propos</a>
        </div>
    </div>
    <div class="mt-4 max-w-xl mx-auto space-y-4 px-2">
        @forelse($posts as $post)
            @include('components.post-card', ['post' => $post])
        @empty
        <div class="card text-center py-10 text-muted">Aucune publication dans ce groupe.</div>
        @endforelse
    </div>
</div>
@endsection
