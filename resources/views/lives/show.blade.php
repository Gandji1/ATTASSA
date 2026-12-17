@extends('layouts.app')
@section('title', ($live->title ?: 'Live').' – '.$live->user->full_name)
@section('content')
@php $owner = $isHost; @endphp
<div class="max-w-6xl mx-auto px-4 py-6" x-data="liveRoom({
    id: {{ $live->id }}, isHost: @js($isHost), status: @js($live->status), ready: @js($livekitReady),
    reactions: {{ (int) $live->reactions_count }},
    invite: @js($invite ? ['status' => $invite->status] : null),
    guests: @js($guests->map(fn($g) => ['id' => $g->user_id, 'name' => $g->user->full_name, 'status' => $g->status])->values())
})">
    <a href="{{ route('lives.index') }}" class="text-sm text-primary">← Lives</a>
    <div class="grid lg:grid-cols-3 gap-6 mt-3">
        {{-- Lecteur --}}
        <div class="lg:col-span-2">
            <div class="video-wrapper bg-black rounded-lg overflow-hidden aspect-16-9 relative">
                <div x-ref="stage" class="lk-stage lk-stage-live" x-show="tiles>0"></div>
                <div x-ref="audio" style="display:none"></div>
                <div x-show="tiles===0" class="w-full h-full flex flex-col items-center justify-center text-white gap-2 text-center px-4">
                    <div class="text-5xl">🎥</div>
                    <p class="text-sm opacity-80" x-show="!ready">Les lives ne sont pas encore disponibles (serveur vidéo non configuré).</p>
                    <p class="text-sm opacity-80" x-show="ready && status==='live' && connection!=='connected'">Connexion au live…</p>
                    <p class="text-sm opacity-80" x-show="ready && status==='live' && connection==='connected'">{{ $owner ? 'Autorisez la caméra pour démarrer.' : 'En attente du flux vidéo du diffuseur…' }}</p>
                    <p class="text-sm opacity-80" x-show="status==='ended'">Ce live est terminé.</p>
                    <p class="text-sm opacity-80" x-show="status==='scheduled'">Ce live est programmé{{ $live->scheduled_at ? ' pour le '.$live->scheduled_at->format('d/m/Y à H:i') : '' }}.</p>
                    <p class="text-sm" x-show="error" x-cloak x-text="error" style="color:#fca5a5"></p>
                </div>
                <span x-show="status==='live'" x-cloak class="live-badge absolute top-3 left-3">● EN DIRECT</span>
                <button x-show="audioBlocked" x-cloak @click="enableAudio()" class="btn btn-primary absolute bottom-3 left-3">🔊 Activer le son</button>
                <div class="absolute inset-0 pointer-events-none overflow-hidden">
                    <template x-for="f in floating" :key="f.id"><span class="lk-float" :style="'left:'+f.x+'%'" x-text="f.emoji"></span></template>
                </div>
            </div>

            {{-- Commandes de l'hôte / de l'invité --}}
            <div class="flex flex-wrap gap-2 mt-3" x-show="room && role!=='viewer'" x-cloak>
                <button class="btn btn-ghost" @click="toggleMic()" x-text="micOn?'🎤 Micro':'🔇 Micro coupé'"></button>
                <button class="btn btn-ghost" @click="toggleCam()" x-text="camOn?'📹 Caméra':'🚫 Caméra coupée'"></button>
                <button class="btn btn-ghost" x-show="role==='guest'" @click="leaveStage()">Quitter la scène</button>
            </div>

            {{-- Invitation reçue --}}
            <div x-show="invite && invite.status==='invited' && !isHost" x-cloak class="card card-body mt-3 flex-row items-center gap-3">
                <span class="flex-1 text-sm">🎙 {{ $live->user->full_name }} vous invite à rejoindre le live en tant qu'invité.</span>
                <button class="btn btn-primary" @click="acceptInvite()">Rejoindre</button>
                <button class="btn btn-ghost" @click="declineInvite()">Refuser</button>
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
                    @if($live->status === 'scheduled')<button class="btn btn-primary" @click="start()">▶ Démarrer maintenant</button>@endif
                    <button class="btn btn-danger" x-show="status!=='ended'" @click="end()">Terminer le live</button>
                @else
                    <button class="btn btn-ghost" @click="react('love')">❤️ Réagir</button>
                    <button class="btn btn-accent" @click="$dispatch('open-badges')">🎁 Envoyer un badge</button>
                @endif
            </div>
        </div>

        <div class="space-y-4">
        @if($owner)
        <div class="card card-body space-y-2" x-show="status!=='ended'">
            <div class="font-semibold text-sm">Invités à l'écran (3 max)</div>
            <template x-for="g in guests" :key="g.id">
                <div class="flex items-center gap-2 text-sm">
                    <span class="flex-1" x-text="g.name"></span>
                    <span class="text-xs text-muted" x-text="g.status==='joined'?'sur scène':'invité'"></span>
                    <button class="btn btn-ghost btn-sm" @click="removeGuest(g.id)">Retirer</button>
                </div>
            </template>
            <p class="text-xs text-muted" x-show="guests.length===0">Invitez un ami à vous rejoindre en direct.</p>
            <select class="select w-full" x-ref="friendPick" @change="inviteFriend($event.target.value, $event.target.selectedOptions[0].text); $event.target.value=''">
                <option value="">+ Inviter un ami…</option>
                @foreach($amis as $a)<option value="{{ $a->id }}">{{ $a->first_name }} {{ $a->last_name }}</option>@endforeach
            </select>
        </div>
        @endif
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
@endsection
