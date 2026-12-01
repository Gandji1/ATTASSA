@extends('layouts.app')
@section('title','Messages')
@section('content')
@php
$other = $conversation->type === 'private' ? $conversation->participants->firstWhere('id','!=',auth()->id()) : null;
@endphp
<div class="flex h-[calc(100vh-3.5rem)]" x-data="messenger({{ $conversation->id }})">
    {{-- En-tête --}}
    <div class="flex-1 flex flex-col">
        <div class="flex items-center gap-3 p-3 border-b shadow-sm" style="border-color:var(--c-border);background:var(--c-card)">
            <img src="{{ $other?->avatar_url ?? asset('images/default-group.png') }}" class="avatar avatar-md">
            <div class="flex-1">
                <p class="font-bold">{{ $other?->full_name ?? $conversation->name }}</p>
                <p class="text-xs text-muted" x-show="partnerTyping">En train d'écrire…</p>
                @if($other)<p class="text-xs" :class="'{{ $other->is_online ? 'text-green-500' : 'text-muted' }}'">{{ $other->is_online ? 'En ligne' : 'Vu '.\Carbon\Carbon::parse($other->last_seen_at)->diffForHumans() }}</p>@endif
            </div>
            {{-- Actions d'appel --}}
            <a href="#" class="btn-ghost p-2" title="Appel audio" @click.prevent="$dispatch('start-call',{conversation_id:{{ $conversation->id }},type:'audio'})">📞</a>
            <a href="#" class="btn-ghost p-2" title="Appel vidéo" @click.prevent="$dispatch('start-call',{conversation_id:{{ $conversation->id }},type:'video'})">📹</a>
        </div>

        {{-- Messages --}}
        <div class="flex-1 overflow-y-auto p-4 space-y-3" x-ref="chatBody" @scroll="if($el.scrollTop===0&&hasMore)page++;loadMessages()">
            <template x-for="msg in messages" :key="msg.id">
                <div :class="msg.sender_id==={{ auth()->id() }}?'flex justify-end':'flex justify-start'" class="flex items-end gap-2">
                    <img x-show="msg.sender_id!=={{ auth()->id() }}" :src="msg.sender?.avatar_url||'/images/default-avatar.png'" class="avatar avatar-sm flex-shrink-0">
                    <div>
                        {{-- Reply preview --}}
                        <div x-show="msg.reply_to" class="text-xs text-muted mb-1 px-2">
                            ↩ <span x-text="msg.reply_to?.sender?.first_name"></span> : <span x-text="msg.reply_to?.content?.substring(0,50)"></span>
                        </div>
                        <div :class="msg.sender_id==={{ auth()->id() }}?'bubble-sent':'bubble-recv'" x-text="msg.content||'[Pièce jointe]'"></div>
                        <div class="flex items-center gap-1 mt-0.5" :class="msg.sender_id==={{ auth()->id() }}?'justify-end':''">
                            <span class="text-[10px] text-muted" x-text="msg.created_at?new Date(msg.created_at).toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}):''"></span>
                            <span x-show="msg.sender_id==={{ auth()->id() }}" class="text-[10px] text-accent">✓✓</span>
                        </div>
                    </div>
                </div>
            </template>
            <div x-show="partnerTyping" class="flex items-center gap-2">
                <img src="{{ $other?->avatar_url ?? asset('images/default-avatar.png') }}" class="avatar avatar-sm">
                <div class="bubble-recv"><span class="flex gap-1"><span class="animate-bounce">.</span><span class="animate-bounce" style="animation-delay:.15s">.</span><span class="animate-bounce" style="animation-delay:.3s">.</span></span></div>
            </div>
        </div>

        {{-- Saisie --}}
        <div class="p-3 border-t" style="border-color:var(--c-border);background:var(--c-card)">
            <div class="flex items-end gap-2">
                <label class="btn-ghost p-2 cursor-pointer flex-shrink-0">
                    <input type="file" multiple class="hidden" @change="addFiles">📎
                </label>
                <textarea x-model="newMessage" @keydown="onKeydown($event)" placeholder="Aa" rows="1" class="textarea-field flex-1 rounded-2xl resize-none max-h-32" style="min-height:40px"></textarea>
                <button @click="send()" :disabled="!newMessage.trim()&&!attachments.length" class="btn-primary p-2.5 rounded-full flex-shrink-0">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection
