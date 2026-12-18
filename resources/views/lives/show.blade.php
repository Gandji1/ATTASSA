@extends('layouts.app')
@section('title', ($live->title ?: 'Live').' – '.$live->user->full_name)
@section('content')
<div class="lv-root" x-data="liveRoom({
    id: {{ $live->id }}, isHost: @js($isHost), status: @js($live->status), ready: @js($livekitReady),
    hostId: {{ $live->user_id }}, hostName: @js($live->user->full_name), title: @js($live->title),
    canModerate: @js($canModerate), following: @js($isFollowing), fanLevel: {{ $fanLevel }},
    snapshot: @js($snapshot), recent: @js($recent), gifts: @js($gifts), balance: {{ $balance }},
    invite: @js($invite ? ['status' => $invite->status] : null),
    guests: @js($guests->map(fn($g) => ['id' => $g->user_id, 'name' => $g->user->full_name, 'status' => $g->status])->values())
})" @click="tap($event)" @touchstart.passive="touchStart($event)" @touchmove.passive="touchMove($event)" @touchend.passive="touchEnd($event)" @wheel.passive="wheel($event)">
  <div class="lv-stage" :class="{ 'lv-ui-off': uiHidden }">

    {{-- Vidéo (LiveKit) --}}
    <div x-ref="stage" class="lk-stage lk-stage-live lv-video" :data-n="tiles" :class="{ 'lv-battle-on': battle && battle.status==='active' }"></div>
    <div x-ref="audio" style="display:none"></div>

    {{-- Fond tant que la vidéo n'est pas là --}}
    <div class="lv-poster" x-show="tiles===0" @if($live->thumbnail_url) style="background-image:url('{{ $live->thumbnail_url }}')" @endif>
        <div class="lv-poster-inner">
            <img src="{{ $live->user->avatar_url }}" class="lv-poster-avatar" alt="">
            <p class="font-bold text-lg">{{ $live->user->full_name }}</p>
            <p class="text-sm opacity-80" x-show="!ready">Les lives ne sont pas encore disponibles (serveur vidéo non configuré).</p>
            <p class="text-sm opacity-80" x-show="ready && status==='live' && connection!=='connected'">Connexion au live…</p>
            <p class="text-sm opacity-80" x-show="ready && status==='live' && connection==='connected'">{{ $isHost ? 'Autorisez la caméra pour démarrer.' : 'En attente du flux vidéo…' }}</p>
            <p class="text-sm opacity-80" x-show="status==='scheduled'">Live programmé{{ $live->scheduled_at ? ' pour le '.$live->scheduled_at->format('d/m à H:i') : '' }}.</p>
            @if($isHost)<button class="btn btn-primary mt-2" x-show="status==='scheduled'" @click="start()" data-no-tap>▶ Démarrer maintenant</button>@endif
            <p class="text-sm" x-show="error" x-cloak x-text="error" style="color:#fca5a5"></p>
        </div>
    </div>
    <div class="lv-shade-top"></div><div class="lv-shade-bottom"></div>

    {{-- ═══ Barre du haut ═══ --}}
    <div class="lv-top" data-no-tap data-no-swipe>
        <div class="lv-host">
            <a href="{{ route('profile.show', $live->user->username) }}"><img src="{{ $live->user->avatar_url }}" class="lv-host-avatar" alt=""></a>
            <div class="lv-host-meta">
                <a href="{{ route('profile.show', $live->user->username) }}" class="lv-host-name">{{ $live->user->full_name }}</a>
                <span class="lv-host-sub">❤️ <span x-text="fmt(likes)"></span></span>
            </div>
            @unless($isHost)
            <button class="lv-follow" x-show="!following" @click.stop="follow()">Suivre</button>
            @endunless
        </div>
        <div class="lv-top-right">
            <button class="lv-gifters" x-show="topGifters.length" x-cloak @click.stop="panel='top'" title="Meilleurs donateurs">
                <template x-for="(g,i) in topGifters" :key="g.id"><img :src="g.avatar" :class="'lv-gifter lv-gifter-'+i" alt=""></template>
            </button>
            <span class="lv-viewers" title="Spectateurs">👁 <span x-text="fmt(viewers)"></span></span>
            <button class="lv-icon-btn" @click.stop="panel='more'" aria-label="Plus">⋯</button>
            <a href="{{ route('lives.index') }}" class="lv-icon-btn" aria-label="Fermer">✕</a>
        </div>
    </div>
    <div class="lv-live-tag" x-show="status==='live'" x-cloak><span class="live-badge">● EN DIRECT</span></div>

    {{-- Objectif --}}
    <div class="lv-goal" x-show="goal" x-cloak data-no-tap>
        <div class="lv-goal-bar"><i :style="'width:'+goalPct()+'%'"></i></div>
        <span class="lv-goal-text">🎯 <span x-text="goal?.label || 'Objectif'"></span> · <span x-text="fmt(giftsTotal)"></span> / <span x-text="fmt(goal?.amount)"></span></span>
    </div>

    {{-- Duel --}}
    <div class="lv-battle" x-show="battle" x-cloak data-no-tap>
        <div class="lv-battle-names"><span x-text="battle?.host.name"></span><span class="lv-battle-clock" x-text="battle?.status==='active' ? battleClock() : 'VS'"></span><span x-text="battle?.opponent.name"></span></div>
        <div class="lv-battle-bar"><i class="lv-b-host" :style="'width:'+battlePct()+'%'"></i><i class="lv-b-opp" :style="'width:'+(100-battlePct())+'%'"></i></div>
        <div class="lv-battle-scores"><b x-text="fmt(battle?.host.score)"></b><b x-text="fmt(battle?.opponent.score)"></b></div>
        <div class="lv-battle-result" x-show="battle && battle.status==='ended'" x-text="'🏆 '+battleWinnerName()"></div>
    </div>

    {{-- Message épinglé --}}
    <div class="lv-pinned" :class="{ 'lv-pinned-low': battle }" x-show="pinned" x-cloak data-no-tap>
        <span>📌 <b x-text="pinned?.user.first_name"></b> <span x-text="pinned?.content"></span></span>
        <button x-show="canModerate" @click.stop="unpin()" aria-label="Détacher">✕</button>
    </div>

    {{-- Invitation à monter sur scène --}}
    <div class="lv-invite" x-show="invite && invite.status==='invited' && !isHost" x-cloak data-no-tap>
        <span>🎙 {{ $live->user->first_name }} vous invite sur scène</span>
        <button class="btn btn-primary btn-sm" @click.stop="acceptInvite()">Rejoindre</button>
        <button class="btn btn-ghost btn-sm" @click.stop="declineInvite()">Refuser</button>
    </div>

    {{-- ═══ Bas : cadeaux reçus + discussion ═══ --}}
    <div class="lv-bottom-left" data-no-tap>
        <div x-ref="cards" class="lv-cards">
            <template x-for="c in cards" :key="c.key">
                <div class="lv-card" :class="'lv-card-t'+c.tier">
                    <img :src="c.sender.avatar" alt="">
                    <div class="lv-card-txt"><b x-text="c.sender.name"></b><span x-text="'a offert '+c.label"></span></div>
                    <span class="lv-card-emoji" x-text="c.emoji"></span>
                    <span class="lv-card-qty" x-show="c.qty>1" :class="'lv-bump-'+(c.bump%2)" x-text="'×'+c.qty"></span>
                </div>
            </template>
        </div>
        <div x-ref="chat" class="lv-chat" data-no-swipe>
            <template x-for="m in messages" :key="m.key">
                <div class="lv-msg" :class="{ 'lv-msg-notice': m.kind!=='msg', 'lv-msg-gift': m.kind==='gift', 'lv-msg-goal': m.kind==='goal' }" @click.stop="openMod(m)">
                    <template x-if="m.kind==='msg'">
                        <span>
                            <span class="lv-lvl" x-show="m.level>0" :data-l="m.level" x-text="'Nv '+m.level"></span>
                            <span class="lv-role" x-show="m.is_host">Hôte</span><span class="lv-role lv-role-mod" x-show="m.is_mod">🛡️</span>
                            <b class="lv-name" x-text="m.user.name"></b> <span x-text="m.content"></span>
                        </span>
                    </template>
                    <template x-if="m.kind!=='msg'"><span x-text="m.text"></span></template>
                </div>
            </template>
        </div>
    </div>

    {{-- Combo : renvoyer le même cadeau --}}
    <button class="lv-combo" x-show="comboLeft>0 && lastGift && status==='live'" x-cloak data-no-tap @click.stop="resendGift()">
        <span x-text="gifts[lastGift?.key]?.emoji"></span><small>×<span x-text="lastGift?.qty"></span></small><i>Combo</i>
    </button>

    {{-- ═══ Barre d'actions ═══ --}}
    <div class="lv-actions" data-no-tap data-no-swipe>
        <template x-if="status==='live'">
            <div class="lv-actions-row">
                <form class="lv-input-wrap" @submit.prevent="send()" x-show="allowComments">
                    <input x-model="chatInput" class="lv-input" maxlength="500" autocomplete="off"
                        :placeholder="muted ? 'Vous êtes réduit au silence' : (slowLeft()>0 ? 'Mode lent : '+slowLeft()+' s' : (slowMode ? 'Dire quelque chose… (mode lent '+slowMode+' s)' : 'Dire quelque chose…'))" :disabled="muted">
                </form>
                <p class="lv-input-off" x-show="!allowComments">Commentaires désactivés</p>
                @unless($isHost)
                <button class="lv-round lv-round-gift" @click.stop="openGifts()" aria-label="Offrir un cadeau">🎁</button>
                <button class="lv-round" @click.stop="share()" aria-label="Partager">↗</button>
                <button class="lv-round lv-round-heart" @click.stop="like()" aria-label="Envoyer un cœur">❤️</button>
                @else
                <button class="lv-round" :class="{ 'lv-off': !micOn }" x-show="room" @click.stop="toggleMic()" aria-label="Micro"><span x-text="micOn?'🎤':'🔇'"></span></button>
                <button class="lv-round" :class="{ 'lv-off': !camOn }" x-show="room" @click.stop="toggleCam()" aria-label="Caméra"><span x-text="camOn?'📹':'🚫'"></span></button>
                <button class="lv-round" x-show="room" @click.stop="flipCamera()" aria-label="Retourner la caméra">🔄</button>
                <button class="lv-round" x-show="room" @click.stop="panel='filters'" aria-label="Filtres">✨</button>
                <button class="lv-round" @click.stop="panel='guests'" aria-label="Invités">👥</button>
                <button class="lv-round" @click.stop="panel='settings'" aria-label="Réglages">⚙️</button>
                <button class="lv-round" x-show="guests.some(g=>g.status==='joined')" @click.stop="panel='battle'" aria-label="Duel">⚔️</button>
                <button class="lv-round lv-round-end" @click.stop="end()" aria-label="Terminer le live">⏹</button>
                @endunless
            </div>
        </template>
        <div class="lv-actions-row" x-show="status==='scheduled' && {{ $isHost ? 'true' : 'false' }}"><button class="btn btn-ghost" @click.stop="panel='settings'">⚙️ Réglages</button></div>
        <div class="lv-stage-tools" x-show="room && role==='guest'" x-cloak>
            <button class="lv-chip" @click.stop="toggleMic()" x-text="micOn?'🎤 Micro':'🔇 Micro coupé'"></button>
            <button class="lv-chip" @click.stop="toggleCam()" x-text="camOn?'📹 Caméra':'🚫 Caméra coupée'"></button>
            <button class="lv-chip" @click.stop="leaveStage()">Quitter la scène</button>
        </div>
    </div>

    {{-- Son bloqué par le navigateur --}}
    <button x-show="audioBlocked" x-cloak @click.stop="enableAudio()" class="lv-audio" data-no-tap>🔊 Activer le son</button>

    {{-- Navigation (glisser) --}}
    @unless($isHost)
    <button class="lv-nav lv-nav-up" @click.stop="go('prev')" data-no-tap aria-label="Live précédent">⌃</button>
    <button class="lv-nav lv-nav-down" @click.stop="go('next')" data-no-tap aria-label="Live suivant">⌄</button>
    @endunless

    {{-- Effets --}}
    <div x-ref="hearts" class="lv-fx"></div>
    <canvas x-ref="fx" class="lv-confetti"></canvas>

    {{-- Gros cadeau plein écran --}}
    <div class="lv-big" x-show="big" x-cloak>
        <div class="lv-big-rays"></div>
        <div class="lv-big-emoji" x-text="big?.emoji"></div>
        <div class="lv-big-banner"><img :src="big?.sender.avatar" alt=""><span><b x-text="big?.sender.name"></b> offre <b x-text="big?.label"></b><template x-if="big && big.quantity>1"><span x-text="' ×'+big.quantity"></span></template></span></div>
    </div>

    {{-- Fin du live (spectateurs) --}}
    <div class="lv-end" x-show="status==='ended' && !isHost && panel!=='summary'" x-cloak data-no-tap>
        <img src="{{ $live->user->avatar_url }}" class="lv-poster-avatar" alt="">
        <h2>Le live est terminé</h2>
        <p class="opacity-80">{{ $live->user->full_name }} a terminé son direct.</p>
        <p class="text-sm opacity-70">👁 <span x-text="fmt(viewers)"></span> · ❤️ <span x-text="fmt(likes)"></span></p>
        <div class="flex gap-2 mt-3">
            <button class="btn btn-primary" x-show="!following" @click.stop="follow()">Suivre</button>
            <button class="btn btn-ghost" @click.stop="go('next')">Autres lives</button>
            <a href="{{ route('lives.index') }}" class="btn btn-ghost">Fermer</a>
        </div>
    </div>

    {{-- ═══ Panneaux (feuilles du bas) ═══ --}}
    <div class="lv-backdrop" x-show="panel" x-cloak @click.stop="if(panel!=='summary') panel=null" data-no-tap data-no-swipe></div>

    {{-- Cadeaux --}}
    <div class="lv-sheet" x-show="panel==='gifts'" x-cloak data-no-tap data-no-swipe @click.stop>
        <div class="lv-sheet-head"><b>Offrir un cadeau</b><span class="lv-balance">💰 <span x-text="fmt(balance)"></span> XOF</span></div>
        <div class="lv-battle-to" x-show="battle && battle.status==='active'">
            <button :class="{ on: giftTo==='host' }" @click="giftTo='host'" x-text="'Pour '+battle?.host.name"></button>
            <button :class="{ on: giftTo==='opponent' }" @click="giftTo='opponent'" x-text="'Pour '+battle?.opponent.name"></button>
        </div>
        <div class="lv-gift-grid">
            <template x-for="(g,k) in gifts" :key="k">
                <button class="lv-gift" :class="{ on: selGift===k }" @click="selGift=k">
                    <span class="lv-gift-emoji" x-text="g.emoji"></span><span class="lv-gift-name" x-text="g.label"></span><span class="lv-gift-price" x-text="fmt(g.price)+' XOF'"></span>
                </button>
            </template>
        </div>
        <div class="lv-sheet-foot">
            <div class="lv-qty"><template x-for="q in [1,5,10,20,50]" :key="q"><button :class="{ on: qty===q }" @click="qty=q" x-text="'×'+q"></button></template></div>
            <button class="btn btn-primary lv-send" :disabled="sending || !selGift" @click="sendGift()">Envoyer · <span x-text="fmt(giftTotal())"></span> XOF</button>
        </div>
    </div>

    {{-- Solde insuffisant --}}
    <div class="lv-sheet" x-show="panel==='topup'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>Solde insuffisant</b></div>
        <p class="p-4 text-sm">Rechargez votre portefeuille Attasa Pay (Mobile Money) pour offrir des cadeaux.</p>
        <div class="p-4 pt-0 flex gap-2"><a href="{{ route('wallet.index') }}" class="btn btn-primary flex-1" target="_blank">Recharger mon portefeuille</a><button class="btn btn-ghost" @click="panel=null">Plus tard</button></div>
    </div>

    {{-- Meilleurs donateurs --}}
    <div class="lv-sheet" x-show="panel==='top'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>🏆 Meilleurs donateurs</b></div>
        <div class="p-3 space-y-2">
            <template x-for="(g,i) in topGifters" :key="g.id"><div class="lv-row"><span class="lv-rank" x-text="i+1"></span><img :src="g.avatar" class="lv-row-avatar" alt=""><span class="flex-1" x-text="g.name"></span><b x-text="fmt(g.total)+' XOF'"></b></div></template>
            <p class="text-sm opacity-70" x-show="!topGifters.length">Soyez le premier à offrir un cadeau !</p>
        </div>
    </div>

    {{-- Plus --}}
    <div class="lv-sheet" x-show="panel==='more'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>Options</b></div>
        <div class="lv-menu">
            <button @click="share(); panel=null">↗ Partager le live</button>
            <button @click="uiHidden=!uiHidden; panel=null" x-text="uiHidden ? '👁 Afficher l\'interface' : '🧼 Masquer l\'interface'"></button>
            @unless($isHost)<button @click="report()">🚩 Signaler ce live</button>@endunless
            <a href="{{ route('lives.index') }}">← Tous les lives</a>
        </div>
    </div>

    {{-- Modération d'un message --}}
    <div class="lv-sheet" x-show="panel==='mod'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b x-text="modTarget?.user.name"></b><small class="opacity-70" x-text="modTarget?.content"></small></div>
        <div class="lv-menu">
            <button @click="modDo('pin')">📌 Épingler ce message</button>
            <button @click="modDo('delete')">🗑 Supprimer le message</button>
            <button @click="modDo('mute')">🔇 Réduire au silence (10 min)</button>
            <button class="lv-danger" @click="modDo('kick')">🚫 Retirer du live</button>
            @if($isHost)<button @click="modDo('moderator')" x-text="modTarget?.is_mod ? '🛡️ Retirer des modérateurs' : '🛡️ Nommer modérateur'"></button>@endif
        </div>
    </div>

    @if($isHost)
    {{-- Filtres --}}
    <div class="lv-sheet" x-show="panel==='filters'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>Filtres</b><small class="opacity-70" x-show="!filtersOk">Non pris en charge par ce navigateur</small></div>
        <div class="lv-filters"><template x-for="(f,k) in filters" :key="k"><button :class="{ on: filterKey===k }" @click="setFilter(k)"><span x-text="f.emoji"></span><small x-text="f.label"></small></button></template></div>
    </div>

    {{-- Invités --}}
    <div class="lv-sheet" x-show="panel==='guests'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>Invités à l'écran (3 max)</b></div>
        <div class="p-3 space-y-2">
            <template x-for="g in guests" :key="g.id"><div class="lv-row"><span class="flex-1" x-text="g.name"></span><small class="opacity-70" x-text="g.status==='joined'?'sur scène':'invité'"></small><button class="btn btn-ghost btn-sm" @click="removeGuest(g.id)">Retirer</button></div></template>
            <p class="text-sm opacity-70" x-show="guests.length===0">Invitez un ami à vous rejoindre en direct.</p>
            <select class="select w-full" @change="inviteFriend($event.target.value, $event.target.selectedOptions[0].text); $event.target.value=''">
                <option value="">+ Inviter un ami…</option>
                @foreach($amis as $a)<option value="{{ $a->id }}">{{ $a->first_name }} {{ $a->last_name }}</option>@endforeach
            </select>
        </div>
    </div>

    {{-- Réglages --}}
    <div class="lv-sheet" x-show="panel==='settings'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>Réglages du live</b></div>
        <div class="p-4 space-y-3">
            <label class="lv-switch"><input type="checkbox" :checked="allowComments" @change="toggleSetting('allow_comments')"> Commentaires activés</label>
            <label class="lv-switch"><input type="checkbox" :checked="allowReactions" @change="toggleSetting('allow_reactions')"> Cœurs activés</label>
            <label class="block text-sm">Mode lent
                <select class="select w-full" x-model="settingsForm.slow"><option value="0">Désactivé</option>@foreach(config('live.slow_mode_options') as $s)@if($s>0)<option value="{{ $s }}">1 message toutes les {{ $s }} s</option>@endif @endforeach</select></label>
            <label class="block text-sm">Objectif de cadeaux (XOF)
                <input class="input w-full" type="number" min="100" step="100" x-model="settingsForm.goal_amount" placeholder="Laisser vide pour aucun"></label>
            <label class="block text-sm" x-show="settingsForm.goal_amount">Intitulé de l'objectif
                <input class="input w-full" maxlength="60" x-model="settingsForm.goal_label" placeholder="Ex. Nouveau micro"></label>
            <button class="btn btn-primary w-full" @click="saveSettings()">Enregistrer</button>
        </div>
    </div>

    {{-- Duel --}}
    <div class="lv-sheet" x-show="panel==='battle'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>⚔️ Duel de cadeaux</b></div>
        <div class="p-4 space-y-3">
            <template x-if="battle && battle.status==='active'"><div><p class="text-sm mb-2">Un duel est en cours ( <b x-text="battleClock()"></b> ).</p><button class="btn btn-danger w-full" @click="endBattle()">Terminer le duel maintenant</button></div></template>
            <template x-if="!battle || battle.status!=='active'">
                <div class="space-y-3">
                    <label class="block text-sm">Adversaire (invité sur scène)
                        <select class="select w-full" x-model="battleForm.opponent"><option value="">Choisir…</option><template x-for="g in guests.filter(g=>g.status==='joined')" :key="g.id"><option :value="g.id" x-text="g.name"></option></template></select></label>
                    <label class="block text-sm">Durée
                        <select class="select w-full" x-model="battleForm.duration"><option value="60">1 minute</option><option value="180">3 minutes</option><option value="300">5 minutes</option><option value="600">10 minutes</option></select></label>
                    <button class="btn btn-primary w-full" @click="startBattle()">Lancer le duel</button>
                </div>
            </template>
        </div>
    </div>

    {{-- Bilan --}}
    <div class="lv-sheet lv-sheet-center" x-show="panel==='summary'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>🎉 Live terminé</b></div>
        <div class="lv-summary" x-show="summary">
            <div><b x-text="fmtDuration(summary?.duration_seconds)"></b><small>Durée</small></div>
            <div><b x-text="fmt(summary?.total_viewers)"></b><small>Spectateurs</small></div>
            <div><b x-text="fmt(summary?.peak_viewers)"></b><small>Pic d'audience</small></div>
            <div><b x-text="fmt(summary?.likes)"></b><small>Cœurs</small></div>
            <div><b x-text="fmt(summary?.comments)"></b><small>Commentaires</small></div>
            <div><b x-text="fmt(summary?.gifts_total)+' XOF'"></b><small>Cadeaux reçus</small></div>
        </div>
        <div class="p-3" x-show="summary && summary.top_gifters.length"><p class="text-sm font-semibold mb-1">🏆 Vos plus grands fans</p>
            <template x-for="(g,i) in (summary?.top_gifters||[])" :key="g.id"><div class="lv-row"><span class="lv-rank" x-text="i+1"></span><img :src="g.avatar" class="lv-row-avatar" alt=""><span class="flex-1" x-text="g.name"></span><b x-text="fmt(g.total)+' XOF'"></b></div></template></div>
        <div class="p-3"><a href="{{ route('lives.index') }}" class="btn btn-primary w-full">Terminer</a></div>
    </div>
    @endif
  </div>
</div>
@endsection
