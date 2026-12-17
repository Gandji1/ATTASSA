@extends('layouts.app')
@section('title','Messages')
@section('content')
@php
$other = $conversation->type === 'private' ? $conversation->participants->firstWhere('id','!=',auth()->id()) : null;
@endphp
<div class="flex h-[calc(100vh-3.5rem)]" x-data="messenger({{ $conversation->id }}, {{ auth()->id() }}, {{ $conversation->type === 'group' ? 'true' : 'false' }})">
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
        <div class="flex-1 overflow-y-auto p-4 space-y-3" x-ref="chatBody" @scroll="onScroll($event)">
            <template x-for="msg in messages" :key="msg.id">
                <div :class="msg.sender_id==={{ auth()->id() }}?'flex justify-end':'flex justify-start'" class="flex items-end gap-2 group">
                    <img x-show="msg.sender_id!=={{ auth()->id() }}" :src="msg.sender?.avatar_url||'/images/default-avatar.svg'" class="avatar avatar-sm flex-shrink-0">
                    <div class="max-w-[75%] relative">
                        <div x-show="msg.reply_to" class="text-xs text-muted mb-1 px-2">
                            ↩ <span x-text="msg.reply_to?.sender?.first_name"></span> : <span x-text="(msg.reply_to?.content||'').substring(0,50)"></span>
                        </div>
                        <div :class="msg.sender_id==={{ auth()->id() }}?'bubble-sent':'bubble-recv'">
                            <template x-if="msg.type==='image'"><img :src="msg.attachment_url" class="rounded-lg max-h-72 mb-1"></template>
                            <template x-if="msg.type==='video'"><video :src="msg.attachment_url" class="rounded-lg max-h-72 mb-1" controls preload="metadata"></video></template>
                            <template x-if="msg.type==='audio'"><audio :src="msg.attachment_url" controls class="max-w-full"></audio></template>
                            <template x-if="msg.type==='file'"><a :href="msg.attachment_url" target="_blank" rel="noopener" class="underline" x-text="'📎 '+(msg.attachment_name||'Fichier')"></a></template>
                            <template x-if="msg.type==='gif'"><img :src="msg.gif_url" class="rounded-lg max-h-56 mb-1"></template>
                            <span x-show="msg.content" x-text="msg.content" style="white-space:pre-wrap"></span>
                        </div>
                        {{-- Réactions --}}
                        <div class="flex flex-wrap gap-1 mt-1" :class="msg.sender_id==={{ auth()->id() }}?'justify-end':''" x-show="groupedReactions(msg).length">
                            <template x-for="r in groupedReactions(msg)" :key="r.emoji">
                                <button type="button" @click="react(msg, r.emoji)" class="text-xs px-1.5 py-0.5 rounded-full border" :class="r.mine?'bg-primary/10 border-primary':''" style="border-color:var(--c-border)">
                                    <span x-text="r.emoji"></span> <span x-text="r.count"></span>
                                </button>
                            </template>
                        </div>
                        {{-- Actions au survol --}}
                        <div class="absolute -top-3 hidden group-hover:flex gap-1 rounded-full px-2 py-0.5 shadow text-sm" :class="msg.sender_id==={{ auth()->id() }}?'right-0':'left-0'" style="background:var(--c-card);border:1px solid var(--c-border)">
                            <button type="button" @click="pickerFor = pickerFor===msg.id ? null : msg.id" title="Réagir">😊</button>
                            <button type="button" @click="setReply(msg)" title="Répondre">↩</button>
                            <button type="button" @click="if(confirm('Supprimer ce message pour vous ? Les autres membres le verront toujours.'))remove(msg,false)" title="Supprimer pour moi" data-del-me>🗑️</button>
                            <button type="button" x-show="msg.sender_id==={{ auth()->id() }}" @click="if(confirm('Supprimer pour tout le monde ?'))remove(msg,true)" title="Supprimer pour tout le monde" data-del-all>🚫</button>
                        </div>
                        <div x-show="pickerFor===msg.id" x-cloak class="absolute z-10 -top-10 flex gap-1 rounded-full px-2 py-1 shadow" :class="msg.sender_id==={{ auth()->id() }}?'right-0':'left-0'" style="background:var(--c-card);border:1px solid var(--c-border)">
                            <template x-for="e in emojis" :key="e"><button type="button" class="text-lg hover:scale-125 transition" @click="react(msg,e)" x-text="e"></button></template>
                        </div>
                        <div class="flex items-center gap-1 mt-0.5" :class="msg.sender_id==={{ auth()->id() }}?'justify-end':''">
                            <span class="text-[10px] text-muted" x-text="msg.created_at?new Date(msg.created_at).toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'}):''"></span>
                            <template x-if="msg.sender_id==={{ auth()->id() }}">
                                <span class="text-[10px]" :class="isRead(msg)?'text-accent':'text-muted'" :title="readLabel(msg)">
                                    <span x-text="isRead(msg)?'✓✓':'✓'"></span> <span x-text="readLabel(msg)"></span>
                                </span>
                            </template>
                        </div>
                    </div>
                </div>
            </template>
            <div x-show="partnerTyping" class="flex items-center gap-2">
                <img src="{{ $other?->avatar_url ?? asset('images/default-avatar.svg') }}" class="avatar avatar-sm">
                <div class="bubble-recv"><span class="flex gap-1"><span class="animate-bounce">.</span><span class="animate-bounce" style="animation-delay:.15s">.</span><span class="animate-bounce" style="animation-delay:.3s">.</span></span></div>
            </div>
        </div>

        {{-- Saisie --}}
        <div class="p-3 border-t" style="border-color:var(--c-border);background:var(--c-card)">
            <div x-show="replyTo" x-cloak class="flex items-center justify-between text-xs text-muted mb-2 px-2">
                <span>↩ Réponse à <strong x-text="replyTo?.sender?.first_name"></strong> : <span x-text="(replyTo?.content||'[Pièce jointe]').substring(0,60)"></span></span>
                <button type="button" @click="replyTo=null">✕</button>
            </div>
            <div x-show="attachments.length" x-cloak class="flex flex-wrap gap-2 mb-2">
                <template x-for="(f,i) in attachments" :key="i"><span class="text-xs px-2 py-1 rounded-full bg-surface">📎 <span x-text="f.name"></span> <button type="button" @click="removeFile(i)">✕</button></span></template>
            </div>
            <div class="flex items-end gap-2">
                <label class="btn-ghost p-2 cursor-pointer flex-shrink-0">
                    <input type="file" multiple class="hidden" @change="addFiles">📎
                </label>
                <textarea x-ref="input" x-model="newMessage" @keydown="onKeydown($event)" placeholder="Aa" rows="1" class="textarea-field flex-1 rounded-2xl resize-none max-h-32" style="min-height:40px"></textarea>
                <button type="button" @click="send()" :disabled="(!newMessage.trim()&&!attachments.length)||sending" class="btn-primary p-2.5 rounded-full flex-shrink-0">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection
