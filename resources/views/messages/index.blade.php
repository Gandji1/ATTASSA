@extends('layouts.app')
@section('title','Messages')
@section('content')
<div class="flex h-[calc(100vh-3.5rem)]">
    {{-- Liste conversations --}}
    <div class="w-80 border-r flex-shrink-0 flex flex-col" style="border-color:var(--c-border);background:var(--c-card)">
        <div class="p-3 border-b" style="border-color:var(--c-border)">
            <div class="flex items-center justify-between mb-2">
                <h2 class="text-xl font-bold">Messages</h2>
                <button class="btn-ghost p-2" onclick="alert('Nouvelle conversation')">✏️</button>
            </div>
            <input type="text" placeholder="Rechercher dans Messenger" class="input-field text-sm">
        </div>
        <div class="flex-1 overflow-y-auto">
            @foreach($conversations as $conv)
            <a href="{{ route('messages.show', $conv['id']) }}" class="flex items-center gap-3 p-3 hover:bg-surface transition cursor-pointer {{ request()->route()->parameter('conversation') == $conv['id'] ? 'bg-surface' : '' }}">
                <div class="relative">
                    <img src="{{ $conv['avatar'] ?? asset('images/default-avatar.png') }}" class="avatar avatar-md">
                    @if($conv['is_online']??false)<div class="online-dot"></div>@endif
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex justify-between items-center">
                        <span class="font-semibold text-sm truncate">{{ $conv['name'] ?? 'Conversation' }}</span>
                        <span class="text-xs text-muted flex-shrink-0">{{ $conv['last_at'] ? \Carbon\Carbon::parse($conv['last_at'])->diffForHumans(null,true) : '' }}</span>
                    </div>
                    <p class="text-xs text-muted truncate">{{ $conv['last_message'] ?? 'Aucun message' }}</p>
                </div>
                @if($conv['unread_count']??0)<span class="badge ml-1 flex-shrink-0">{{ $conv['unread_count'] }}</span>@endif
            </a>
            @endforeach
        </div>
    </div>
    {{-- Placeholder si aucune conversation ouverte --}}
    <div class="flex-1 flex items-center justify-center flex-col gap-4 text-center p-8">
        <svg class="w-20 h-20 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
        <h3 class="text-xl font-bold">Vos messages</h3>
        <p class="text-muted text-sm">Envoyez des messages privés à vos amis et votre famille</p>
        <button class="btn-primary px-6">Nouvelle conversation</button>
    </div>
</div>
@endsection
