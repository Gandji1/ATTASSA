@extends('layouts.app')
@section('title','Groupes')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">{{ __('Groupes') }}</h1>
        <a href="{{ route('groups.create') }}" class="btn-primary">{{ __('+ Créer un groupe') }}</a>
    </div>
    @if($myGroups->count())
    <h2 class="text-lg font-semibold mb-3">{{ __('Mes groupes') }}</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-8">
        @foreach($myGroups as $group)
        <a href="{{ route('groups.show', $group) }}" class="card card-body flex items-center gap-3 hover:shadow-card-hover transition">
            <img src="{{ $group->avatar_url }}" class="avatar avatar-md rounded-lg">
            <div class="flex-1 min-w-0">
                <p class="font-semibold truncate">{{ $group->name }}</p>
                <p class="text-xs text-muted"><x-icon :name="$group->privacy === 'public' ? 'globe' : 'lock'" class="inline-block w-3.5 h-3.5 align-[-0.15em]" /> {{ ucfirst($group->privacy) }} · {{ number_format($group->members_count) }} membres</p>
            </div>
        </a>
        @endforeach
    </div>
    @endif
    <h2 class="text-lg font-semibold mb-3">{{ __('Groupes suggérés') }}</h2>
    @if($suggestions->isEmpty())
    <x-empty icon="🏘️" :title="__('Aucun groupe à vous proposer')" :text="__('Créez un groupe autour d\'une passion, d\'un quartier ou d\'un métier et invitez vos amis.')" :href="route('groups.create')" action="Créer un groupe"/>
    @endif
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach($suggestions as $group)
        <div class="card card-body flex items-center gap-3">
            <img src="{{ $group->avatar_url }}" class="avatar avatar-md rounded-lg">
            <div class="flex-1 min-w-0">
                <a href="{{ route('groups.show', $group) }}" class="font-semibold hover:underline block truncate">{{ $group->name }}</a>
                <p class="text-xs text-muted">{{ number_format($group->members_count) }} membres · {{ $group->category }}</p>
            </div>
            <button onclick="fetch('{{ route('groups.join', $group) }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(async r=>{const d=await r.json();this.textContent=r.ok?(d.status==='approved'?'✓ Rejoint':'⏳ En attente'):(d.message||'Refusé')})" class="btn-accent text-xs px-3 py-1 flex-shrink-0">{{ __('Rejoindre') }}</button>
        </div>
        @endforeach
    </div>
</div>
@endsection
