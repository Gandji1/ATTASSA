@extends('layouts.app')
@section('title','Notifications')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-bold">Notifications</h1>
        <button onclick="fetch('/notifications/mark-all-read',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="btn-ghost text-sm">Tout marquer comme lu</button>
    </div>
    <div class="space-y-2">
        @forelse($notifications as $notif)
        <div class="card flex items-start gap-3 {{ $notif->read_at ? '' : 'border-l-4' }}" style="{{ $notif->read_at ? '' : 'border-left-color:var(--c-primary)' }}">
            <img src="{{ $notif->data['sender_avatar'] ?? asset('images/default-avatar.svg') }}" class="avatar avatar-md flex-shrink-0">
            <div class="flex-1">
                <p class="text-sm">{{ $notif->data['message'] ?? '' }}</p>
                <p class="text-xs text-muted mt-1">{{ $notif->created_at->diffForHumans() }}</p>
            </div>
            @if(!$notif->read_at)<div class="w-2.5 h-2.5 rounded-full bg-primary flex-shrink-0 mt-1"></div>@endif
        </div>
        @empty
        <div class="text-center py-16 text-muted">
            <svg class="w-16 h-16 mx-auto mb-4 opacity-30" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
            <p>Aucune notification</p>
        </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $notifications->links() }}</div>
</div>
@endsection
