@extends('layouts.app')
@section('title','Notifications')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-bold">{{ __('Notifications') }}</h1>
        <button onclick="act('/notifications/mark-all-read','POST').then(()=>location.reload()).catch(()=>{})" class="btn-ghost text-sm">{{ __('Tout marquer comme lu') }}</button>
    </div>
    <div class="space-y-2" data-direct="notifications" data-direct-quand="notification" data-signature="{{ md5($notifications->map(fn ($n) => $n->id.($n->read_at ? 1 : 0))->implode(',')) }}">
        @forelse($notifications as $notif)
        <a href="{{ $notif->data['url'] ?? '#' }}" class="card flex items-start gap-3 hover:bg-hover {{ $notif->read_at ? '' : 'border-l-4' }}" style="text-decoration:none;color:inherit;{{ $notif->read_at ? '' : 'border-left-color:var(--c-primary)' }}">
            <img src="{{ $notif->data['sender_avatar'] ?? asset('images/default-avatar.svg') }}" class="avatar avatar-md flex-shrink-0">
            <div class="flex-1">
                <p class="text-sm">{{ $notif->data['message'] ?? '' }}</p>
                <p class="text-xs text-muted mt-1">{{ $notif->created_at->diffForHumans() }}</p>
            </div>
            @if(!$notif->read_at)<div class="w-2.5 h-2.5 rounded-full bg-primary flex-shrink-0 mt-1"></div>@endif
        </a>
        @empty
        <x-empty icon="🔔" :title="__('Aucune notification')" :text="__('Les réactions, commentaires, cadeaux et demandes d\'amis apparaîtront ici.')"/>
        @endforelse
    </div>
    <div class="mt-4">{{ $notifications->links() }}</div>
</div>
@endsection
