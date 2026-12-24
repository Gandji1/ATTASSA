@extends('layouts.app')
@section('no_bottom_nav', '1')
@section('title','Messages')
@section('content')
<div class="flex h-[calc(100dvh-3.5rem)]" x-data="messagesHome()">
    {{-- Liste conversations --}}
    <div class="w-full md:w-80 border-r flex-shrink-0 flex flex-col" style="border-color:var(--c-border);background:var(--c-card)">
        <div class="p-3 border-b" style="border-color:var(--c-border)">
            <div class="flex items-center justify-between mb-2">
                <h2 class="text-xl font-bold">{{ __('Messages') }}</h2>
                <button type="button" class="btn-ghost p-2" title="{{ __('Nouvelle conversation') }}" @click="openNew()"><x-icon name="pencil" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>
            </div>
            <input type="search" x-model="q" @input.debounce.300ms="searchMessages()" placeholder="{{ __('Rechercher une conversation ou un message') }}" class="input-field text-sm" maxlength="100">
            <div class="flex gap-3 mt-2 text-xs">
                <a href="{{ route('messages.index') }}" class="{{ $archived ? 'text-muted' : 'font-semibold text-primary' }}">{{ __('Discussions') }}</a>
                <a href="{{ route('messages.index', ['archived' => 1]) }}" class="{{ $archived ? 'font-semibold text-primary' : 'text-muted' }}">Archivées @if(!$archived && $archivedCount)({{ $archivedCount }})@endif</a>
            </div>
        </div>
        <div class="flex-1 overflow-y-auto">
            <template x-if="results.length">
                <div class="border-b" style="border-color:var(--c-border)">
                    <p class="px-3 pt-2 text-xs font-semibold text-muted">{{ __('Messages trouvés') }}</p>
                    <template x-for="r in results" :key="r.message_id">
                        <a :href="'/messages/'+r.conversation_id" class="block px-3 py-2 hover:bg-surface">
                            <span class="text-sm font-semibold" x-text="r.name"></span>
                            <span class="block text-xs text-muted truncate" x-text="r.snippet"></span>
                        </a>
                    </template>
                </div>
            </template>
            @if($conversations->isEmpty())
            <p class="p-6 text-center text-sm text-muted">{{ $archived ? 'Aucune conversation archivée.' : 'Aucune conversation pour l\'instant. Cliquez sur le crayon pour écrire à un ami.' }}</p>
            @endif
            @foreach($conversations as $conv)
            <a href="{{ route('messages.show', $conv['id']) }}" data-name="{{ mb_strtolower($conv['name'] ?? '') }}" x-show="!q || $el.dataset.name.includes(q.toLowerCase())" class="flex items-center gap-3 p-3 hover:bg-surface transition cursor-pointer {{ request()->route()->parameter('conversation') == $conv['id'] ? 'bg-surface' : '' }}">
                <div class="relative">
                    <img src="{{ $conv['avatar'] ?? asset('images/default-avatar.svg') }}" class="avatar avatar-md">
                    @if($conv['is_online']??false)<div class="online-dot"></div>@endif
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex justify-between items-center">
                        <span class="font-semibold text-sm truncate">{{ $conv['name'] ?? 'Conversation' }}</span>
                        <span class="text-xs text-muted flex-shrink-0">{{ $conv['last_at'] ? \Carbon\Carbon::parse($conv['last_at'])->diffForHumans(null,true) : '' }}</span>
                    </div>
                    @if($conv['listing_title'] ?? null)<p class="text-xs truncate" style="color:var(--c-primary)"><x-icon name="cart" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ $conv['listing_title'] }}</p>@endif
                    <p class="text-xs text-muted truncate">{{ $conv['last_message'] ?? 'Aucun message' }}</p>
                </div>
                @if($conv['unread_count']??0)<span class="badge ml-1 flex-shrink-0">{{ $conv['unread_count'] }}</span>@endif
            </a>
            @endforeach
        </div>
    </div>
    {{-- Placeholder si aucune conversation ouverte --}}
    <div class="hidden md:flex flex-1 items-center justify-center flex-col gap-4 text-center p-8">
        <svg class="w-20 h-20 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
        <h3 class="text-xl font-bold">{{ __('Vos messages') }}</h3>
        <p class="text-muted text-sm">{{ __('Envoyez des messages privés à vos amis et votre famille') }}</p>
        <button type="button" class="btn-primary px-6" @click="openNew()">{{ __('Nouvelle conversation') }}</button>
    </div>

    {{-- Nouvelle conversation --}}
    <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background:rgba(0,0,0,.5)" @keydown.escape.window="modal=false" @click.self="modal=false">
        <div class="card p-5 w-full max-w-md max-h-[85vh] flex flex-col">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-bold text-lg" x-text="group ? 'Nouveau groupe' : trad('Nouvelle conversation')"></h3>
                <button type="button" @click="modal=false" class="btn-ghost p-1">✕</button>
            </div>
            <div class="flex gap-2 mb-3">
                <button type="button" @click="group=false;picked=[]" :class="!group?'btn-primary':'btn-ghost'" class="flex-1 text-sm"><x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Privée') }}</button>
                <button type="button" @click="group=true" :class="group?'btn-primary':'btn-ghost'" class="flex-1 text-sm"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Groupe') }}</button>
            </div>
            <input x-show="group" type="text" x-model="groupName" maxlength="100" class="input-field mb-2" placeholder="{{ __('Nom du groupe') }}">
            <div x-show="picked.length" class="flex flex-wrap gap-1 mb-2">
                <template x-for="p in picked" :key="p.id"><span class="text-xs px-2 py-1 rounded-full bg-surface"><span x-text="p.name"></span> <button type="button" @click="toggle(p)">✕</button></span></template>
            </div>
            <input type="search" x-model="cq" @input.debounce.300ms="loadContacts()" class="input-field mb-2" placeholder="Rechercher un membre (nom, @pseudo, e-mail)" maxlength="100">
            <div class="flex-1 overflow-y-auto min-h-[8rem] border rounded-xl" style="border-color:var(--c-border)">
                <template x-for="u in contacts" :key="u.id">
                    <button type="button" @click="choose(u)" class="w-full flex items-center gap-3 p-2.5 text-left hover:bg-surface">
                        <img :src="u.avatar_url||'/images/default-avatar.svg'" class="avatar avatar-sm">
                        <span class="flex-1 min-w-0"><span class="block text-sm font-semibold truncate" x-text="u.name"></span><span class="block text-xs text-muted" x-text="'@'+u.username+(u.is_friend?' · ami':'')"></span></span>
                        <span x-show="group && isPicked(u)" class="text-primary">✓</span>
                    </button>
                </template>
                <p x-show="!contacts.length && !loading" class="p-4 text-center text-sm text-muted" x-text="cq ? 'Aucun membre trouvé.' : 'Vous n\'avez pas encore d\'amis : recherchez un membre par son nom.'"></p>
            </div>
            <p class="text-sm text-red-600 mt-2" x-text="err" x-show="err"></p>
            <button x-show="group" type="button" class="btn-primary w-full mt-3" :disabled="busy||!picked.length||!groupName.trim()" @click="createGroup()">{{ __('Créer le groupe') }}</button>
        </div>
    </div>
</div>
<script>
function messagesHome(){
    const csrf=document.querySelector('meta[name=csrf-token]').content;
    const call=async(url,method='GET',body)=>{const r=await fetch(url,{method,headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},body:body?JSON.stringify(body):undefined});const d=await r.json().catch(()=>({}));if(!r.ok)throw new Error(d.message||(d.errors?Object.values(d.errors)[0][0]:'Action impossible.'));return d;};
    return {
        q:'', results:[], modal:false, group:false, groupName:'', cq:'', contacts:[], picked:[], loading:false, busy:false, err:'',
        async searchMessages(){ if(this.q.trim().length<2){this.results=[];return;} try{ this.results=await call('{{ route('messages.search') }}?q='+encodeURIComponent(this.q.trim())); }catch(e){ this.results=[]; } },
        async openNew(){ this.modal=true; this.err=''; this.cq=''; this.picked=[]; this.group=false; this.groupName=''; await this.loadContacts(); },
        async loadContacts(){ this.loading=true; try{ this.contacts=await call('{{ route('conversations.contacts') }}?q='+encodeURIComponent(this.cq.trim())); }catch(e){ this.contacts=[]; this.err=e.message; } this.loading=false; },
        isPicked(u){ return this.picked.some(p=>p.id===u.id); },
        toggle(u){ this.picked=this.isPicked(u)?this.picked.filter(p=>p.id!==u.id):[...this.picked,u]; },
        async choose(u){ if(this.group){ this.toggle(u); return; } this.err=''; try{ const d=await call('{{ route('conversations.private') }}','POST',{user_id:u.id}); window.location='/messages/'+d.conversation_id; }catch(e){ this.err=e.message; } },
        async createGroup(){ this.busy=true; this.err=''; try{ const d=await call('{{ route('conversations.group') }}','POST',{name:this.groupName.trim(),member_ids:this.picked.map(p=>p.id)}); window.location='/messages/'+d.conversation_id; }catch(e){ this.err=e.message; this.busy=false; } },
    };
}
</script>
@endsection
