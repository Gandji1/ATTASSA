@extends('layouts.app')
@section('title', $group->name.' — Membres')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <div class="flex items-center gap-4 mb-6">
        <img src="{{ $group->avatar_url }}" class="avatar avatar-lg rounded-xl">
        <div>
            <h1 class="text-xl font-bold">{{ $group->name }}</h1>
            <p class="text-muted text-sm">{{ number_format($group->members_count) }} membres</p>
        </div>
    </div>

    @if($pendingMembers->count() && $isAdmin)
    <div class="card mb-6">
        <h3 class="font-bold mb-3">⏳ Demandes en attente ({{ $pendingMembers->count() }})</h3>
        <div class="space-y-3">
            @foreach($pendingMembers as $member)
            <div class="flex items-center gap-3">
                <img src="{{ $member->user->avatar_url }}" class="avatar avatar-sm">
                <div class="flex-1">
                    <a href="{{ $member->user->profile_url }}" class="font-semibold text-sm hover:underline">{{ $member->user->full_name }}</a>
                    <p class="text-xs text-muted">Demande envoyée {{ $member->created_at->diffForHumans() }}</p>
                </div>
                <div class="flex gap-2">
                    <button onclick="fetch('/groups/{{ $group->id }}/members/{{ $member->id }}/approve',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.closest('.flex').remove())" class="btn-primary text-xs py-1.5 px-3">✓ Accepter</button>
                    <button onclick="fetch('/groups/{{ $group->id }}/users/{{ $member->user_id }}/ban',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.closest('.flex').remove())" class="btn-ghost text-xs py-1.5 px-3">✗ Refuser</button>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    <div class="card">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold">Tous les membres</h3>
            <input type="text" placeholder="Rechercher…" class="input-field w-48 text-sm" oninput="const q=this.value.toLowerCase();document.querySelectorAll('[data-member-name]').forEach(el=>el.closest('.flex').style.display=el.textContent.toLowerCase().includes(q)?'':'none')">
        </div>
        <div class="space-y-3">
            @forelse($members as $member)
            <div class="flex items-center gap-3">
                <img src="{{ $member->user->avatar_url }}" class="avatar avatar-sm">
                <div class="flex-1 min-w-0">
                    <a href="{{ $member->user->profile_url }}" class="font-semibold text-sm hover:underline" data-member-name>{{ $member->user->full_name }}</a>
                    @if($member->role !== 'member')<span class="badge text-xs ml-2">{{ ucfirst($member->role) }}</span>@endif
                    <p class="text-xs text-muted">Membre depuis {{ $member->approved_at?->format('d M Y') ?? 'N/A' }}</p>
                </div>
                @if($isAdmin && $member->user_id !== auth()->id())
                <div x-data="{open:false}" @click.outside="open=false">
                    <button @click="open=!open" class="btn-ghost p-2">⋯</button>
                    <div x-show="open" x-cloak class="dropdown-menu">
                        <button onclick="fetch('/groups/{{ $group->id }}/users/{{ $member->user_id }}/ban',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({reason:'Non-respect des règles'})}).then(()=>location.reload())" class="dropdown-item danger">🚫 Exclure</button>
                    </div>
                </div>
                @endif
            </div>
            @empty
            <p class="text-muted text-center py-6">Aucun membre.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $members->links() }}</div>
    </div>
</div>
@endsection
