{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title', ($live->title ?: 'Live').' – '.$live->user->full_name)
@section('content')
@php $owner = $live->user_id === auth()->id(); @endphp
<div class="max-w-6xl mx-auto px-4 py-6" x-data="liveRoom({{ $live->id }})">
    <a href="{{ route('lives.index') }}" class="text-sm text-primary">← Lives</a>
    <div class="grid lg:grid-cols-3 gap-6 mt-3">
        {{-- Lecteur --}}
        <div class="lg:col-span-2">
            <div class="video-wrapper bg-black rounded-lg overflow-hidden aspect-16-9 relative">
                @if($live->playback_url)
                    <video src="{{ $live->playback_url }}" controls autoplay playsinline class="w-full h-full"></video>
                @else
                    <div class="w-full h-full flex flex-col items-center justify-center text-white gap-2">
                        <div class="text-5xl">🎥</div>
                        <p class="text-sm opacity-80">
                            {{ $live->status === 'live' ? 'En attente du flux vidéo du diffuseur…' : 'Ce live est '.($live->status === 'ended' ? 'terminé' : 'programmé').'.' }}
                        </p>
                    </div>
                @endif
                @if($live->status === 'live')<span class="live-badge absolute top-3 left-3">● EN DIRECT</span>@endif
            </div>

            <h1 class="text-xl font-bold mt-4">{{ $live->title ?: 'Live de '.$live->user->full_name }}</h1>
            @if($live->description)<p class="text-sm text-muted mt-1">{{ $live->description }}</p>@endif

            <div class="flex flex-wrap items-center gap-3 mt-4">
                <img src="{{ $live->user->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-md">
                <div class="flex-1 min-w-0">
                    <a href="{{ route('profile.show', $live->user->username) }}" class="font-semibold">{{ $live->user->full_name }}</a>
                    <div class="text-xs text-muted">👁 {{ number_format($live->total_viewers) }} spectateurs · ❤️ <span x-text="reactions">{{ $live->reactions_count }}</span></div>
                </div>
                @if($owner)
                    <button class="btn btn-danger" @click="end()">Terminer le live</button>
                @else
                    <button class="btn btn-ghost" @click="react('love')">❤️ Réagir</button>
                    <button class="btn btn-accent" @click="$dispatch('open-badges')">🎁 Envoyer un badge</button>
                @endif
            </div>
        </div>

        {{-- Chat --}}
        <div class="card card-flush flex flex-col" style="max-height:34rem">
            <div class="p-3 font-semibold" style="border-bottom:1px solid var(--c-border)">Discussion en direct</div>
            <div class="live-chat-list flex-1 overflow-y-auto p-3 space-y-2" id="live-chat">
                @forelse($live->messages()->with('user')->limit(100)->get() as $msg)
                <div class="live-chat-msg text-sm">
                    <b>{{ $msg->user->first_name }}</b> {{ $msg->content }}
                </div>
                @empty
                <p class="text-sm text-muted" id="chat-empty">Aucun message pour l'instant.</p>
                @endforelse
            </div>
            @if($live->allow_comments && $live->status === 'live')
            <form class="p-3 flex gap-2" style="border-top:1px solid var(--c-border)" @submit.prevent="send()">
                <input x-model="message" class="input flex-1" placeholder="Votre message…" maxlength="500" required>
                <button class="btn btn-primary">Envoyer</button>
            </form>
            @else
            <p class="p-3 text-sm text-muted" style="border-top:1px solid var(--c-border)">Les commentaires sont désactivés.</p>
            @endif
        </div>
    </div>

    {{-- Modale badges --}}
    <div x-show="badgesOpen" x-cloak class="modal-backdrop" @open-badges.window="loadBadges()" @click.self="badgesOpen=false">
        <div class="modal modal-sm">
            <div class="modal-header"><h2 class="modal-title">Envoyer un badge</h2>
                <button class="btn-close" @click="badgesOpen=false">&times;</button></div>
            <div class="modal-body space-y-2">
                <template x-for="(b, k) in badges" :key="k">
                    <button class="btn btn-ghost w-full flex justify-between" @click="buy(k)">
                        <span><span x-text="b.emoji"></span> <span x-text="b.label"></span></span>
                        <span x-text="b.price + ' XOF'"></span>
                    </button>
                </template>
                <p x-show="badgeMsg" x-text="badgeMsg" class="text-sm text-primary"></p>
            </div>
        </div>
    </div>
</div>
@push('scripts')
<script>
function liveRoom(id){
    const h={'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'};
    const jh={...h,'Content-Type':'application/json'};
    return {
        message:'', reactions:{{ $live->reactions_count ?? 0 }}, badges:{}, badgesOpen:false, badgeMsg:'',
        async send(){
            const txt=this.message; if(!txt.trim()) return; this.message='';
            const r=await fetch(`/live/${id}/message`,{method:'POST',headers:jh,body:JSON.stringify({message:txt})});
            if(r.ok){
                const m=await r.json();
                document.getElementById('chat-empty')?.remove();
                const el=document.createElement('div'); el.className='live-chat-msg text-sm';
                el.innerHTML='<b></b> <span></span>';
                el.querySelector('b').textContent=(m.user?.first_name)||'Moi';
                el.querySelector('span').textContent=m.content||txt;
                const list=document.getElementById('live-chat'); list.appendChild(el); list.scrollTop=list.scrollHeight;
            }
        },
        async react(type){ const r=await fetch(`/live/${id}/react`,{method:'POST',headers:jh,body:JSON.stringify({type})}); if(r.ok) this.reactions++; },
        async loadBadges(){ this.badgesOpen=true; const r=await fetch('/live/badges',{headers:h}); if(r.ok) this.badges=await r.json(); },
        async buy(type){
            const r=await fetch(`/live/${id}/badges`,{method:'POST',headers:jh,body:JSON.stringify({badge_type:type,quantity:1})});
            const d=await r.json().catch(()=>({}));
            this.badgeMsg = r.ok ? 'Badge envoyé. Nouveau solde : '+d.balance+' XOF' : (d.message||'Solde insuffisant.');
        },
        async end(){ if(!window.confirm('Terminer ce live ?')) return; await fetch(`/live/${id}/end`,{method:'POST',headers:h}); location.href='/live'; },
    };
}
</script>
@endpush
@endsection
