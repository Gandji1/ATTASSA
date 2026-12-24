@extends('layouts.app')
@section('title', $group->name.' — Membres')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <div class="flex items-center gap-4 mb-6">
        <img src="{{ $group->avatar_url }}" class="avatar avatar-lg rounded-xl">
        <div>
            <h1 class="text-xl font-bold">{{ $group->name }}</h1>
            <p class="text-muted text-sm">{{ number_format($group->members_count) }} membres · <span class="text-green-700 font-semibold"><x-icon name="dot" class="inline-block w-3 h-3 align-[-0.1em] text-green-500" /> {{ number_format($group->onlineMembersCount()) }} en ligne</span></p>
        </div>
    </div>

    @if($pendingMembers->count() && $isAdmin)
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-3">⏳ Demandes en attente ({{ $pendingMembers->count() }})</h3>
        <div class="space-y-3">
            @foreach($pendingMembers as $member)
            <div class="flex items-center gap-3">
                <img src="{{ $member->user->avatar_url }}" class="avatar avatar-sm">
                <div class="flex-1">
                    <a href="{{ $member->user->profile_url }}" class="font-semibold text-sm hover:underline">{{ $member->user->full_name }}</a>
                    <p class="text-xs text-muted">Demande envoyée {{ $member->created_at->diffForHumans() }}</p>
                    @foreach((array) $member->question_answers as $qa)
                    <p class="text-xs mt-1" data-join-answer><span class="text-muted">{{ $qa['question'] ?? '' }}</span><br><b>{{ $qa['answer'] ?? '' }}</b></p>
                    @endforeach
                </div>
                <div class="flex gap-2">
                    <button onclick="fetch('{{ route('groups.approve', [$group, $member]) }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.closest('.flex').remove())" class="btn-primary text-xs py-1.5 px-3">{{ __('✓ Accepter') }}</button>
                    <button onclick="fetch('{{ route('groups.reject', [$group, $member]) }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.closest('.flex').remove())" class="btn-ghost text-xs py-1.5 px-3">{{ __('✗ Refuser') }}</button>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    @if($bans->isNotEmpty())
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-3"><x-icon name="ban" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Membres exclus ({{ $bans->count() }})</h3>
        @foreach($bans as $b)
        <div class="flex items-center gap-3 py-2 border-b last:border-0" style="border-color:var(--c-border)">
            <img src="{{ $b->user->avatar_url }}" class="avatar avatar-sm">
            <div class="flex-1"><p class="font-semibold text-sm">{{ $b->user->full_name }}</p>
            <p class="text-xs text-muted">{{ $b->banned_until ? "Jusqu'au ".$b->banned_until->format('d/m/Y') : 'Définitif' }}{{ $b->reason ? ' · '.$b->reason : '' }} · par {{ $b->bannedBy?->full_name }}</p></div>
            <button onclick="act('{{ route('groups.unban', [$group, $b->user_id]) }}','DELETE').then(()=>location.reload()).catch(()=>{})" class="btn-ghost text-xs">{{ __('Réintégrer') }}</button>
        </div>
        @endforeach
    </div>
    @endif

    <div class="card card-body">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold">{{ __('Tous les membres') }}</h3>
            <input type="text" placeholder="{{ __('Rechercher…') }}" class="input-field w-48 text-sm" oninput="const q=this.value.toLowerCase();document.querySelectorAll('[data-member-name]').forEach(el=>el.closest('.flex').style.display=el.textContent.toLowerCase().includes(q)?'':'none')">
        </div>
        <div class="space-y-3">
            @forelse($members as $member)
            <div class="flex items-center gap-3">
                <span class="relative"><img src="{{ $member->user->avatar_url }}" class="avatar avatar-sm">@if($member->user->is_online)<span class="absolute bottom-0 right-0 w-2.5 h-2.5 rounded-full bg-green-500 border-2 border-white" title="{{ __('En ligne') }}"></span>@endif</span>
                <div class="flex-1 min-w-0">
                    <a href="{{ $member->user->profile_url }}" class="font-semibold text-sm hover:underline" data-member-name>{{ $member->user->full_name }}</a>
                    @if($member->role !== 'member')<span class="badge text-xs ml-2">{{ ucfirst($member->role) }}</span>@endif
                    <p class="text-xs text-muted">Membre depuis {{ $member->approved_at?->format('d M Y') ?? 'N/A' }}</p>
                </div>
                @if($isAdmin && $member->user_id !== auth()->id())
                <div x-data="{open:false}" @click.outside="open=false">
                    <button @click="open=!open" class="btn-ghost p-2">⋯</button>
                    <div x-show="open" x-cloak class="dropdown-menu">
                        @if($member->user_id !== $group->user_id && ($member->role === 'member' || ($member->role === 'moderator' && $isAdmin)))
                        <button onclick="const r=prompt('Motif de l\'exclusion (optionnel) :');if(r===null)return;const d=prompt('Durée en jours (vide = définitive) :','');fetch('{{ route('groups.ban', [$group, $member->user_id]) }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({reason:r||null,duration_days:d?parseInt(d):null})}).then(async x=>{if(x.ok)location.reload();else alert((await x.json()).message||'Refusé')})" class="dropdown-item danger"><x-icon name="ban" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Exclure') }}</button>
                        @endif
                    </div>
                </div>
                @endif
            </div>
            @empty
            <p class="text-muted text-center py-6">{{ __('Aucun membre.') }}</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $members->links() }}</div>
    </div>
</div>
@endsection
