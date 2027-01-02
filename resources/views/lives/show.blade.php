@extends('layouts.app')
@section('no_back', true)
@section('title', ($live->title ?: 'Live').' – '.$live->user->full_name)
@section('no_bottom_nav', '1')
@section('content')
@include('partials.live-icons')
<div class="lv-root" x-data="liveRoom({
    id: {{ $live->id }}, isHost: @js($isHost), status: @js($live->status), ready: @js($livekitReady),
    hostId: {{ $live->user_id }}, hostName: @js($live->user->full_name), title: @js($live->title),
    canModerate: @js($canModerate), following: @js($isFollowing), fanLevel: {{ $fanLevel }},
    snapshot: @js($snapshot), recent: @js($recent), gifts: @js($gifts), balance: {{ $balance }}, dotation: {{ $dotation }},
    invite: @js($invite && in_array($invite->status, ['requested', 'invited', 'joined'], true) ? ['status' => $invite->status] : null),
    guests: @js($guests->map(fn($g) => ['id' => $g->user_id, 'name' => $g->user->full_name, 'status' => $g->status])->values()),
    favorite: @js($isFavorite ?? false),
    record: @js($isHost && $live->record)
})" @click="tap($event)" @pointerdown="holdStart($event)" @pointermove="holdMove($event)" @pointerup="holdEnd()" @pointercancel="holdEnd()" @contextmenu="if(!$event.target.closest('input,textarea')) $event.preventDefault()" @touchstart.passive="touchStart($event)" @touchmove.passive="touchMove($event)" @touchend.passive="touchEnd($event)" @wheel.passive="wheel($event)">
  <div class="lv-stage {{ $isHost ? 'lv-is-host' : '' }}" :class="{ 'lv-ui-off': uiHidden, 'lv-multi': slotN > 1 || tiles > 1, 'lv-guest': role==='guest', 'lv-partage': (lien && !lienMasque) || ecranVisible(), 'lv-partage-haut': lienHaut() || (ecranVisible() && ecranHaut) }">

    {{-- Vidéo (LiveKit) --}}
    <div x-ref="stage" :data-no-swipe="showAll ? '' : null" class="lk-stage lk-stage-live lv-video" :data-n="slotN || tiles" :data-cols="gridCols" :data-layout="effLayout" :class="{ 'lv-battle-on': battle && battle.status==='active' }"></div>
    {{-- Coupure : l'animateur doit savoir qu'on ne l'entend plus, pendant que la reprise se fait toute seule --}}
    <div class="lv-lost" x-show="status==='live' && (recovering || connection==='reconnecting')" x-cloak role="status" data-lost>
        <span class="lv-lost-dot"></span><span>{{ $isHost ? __('Connexion perdue : vos spectateurs ne vous entendent plus. Reconnexion…') : __('Connexion perdue. Reconnexion…') }}</span>
    </div>
    <div class="lv-lost" x-show="elsewhere" x-cloak data-no-tap>
        <span>{{ __('Ce live est ouvert sur un autre appareil.') }}</span>
        <button type="button" class="lv-lost-btn" @click="takeBack()">{{ __('Reprendre ici') }}</button>
    </div>
    <div x-ref="audio" style="display:none"></div>
    <button type="button" class="lv-more" x-show="hiddenN > 0 || showAll" x-cloak data-no-tap data-no-swipe @click.stop="toggleAll()" data-more-btn>
        <svg class="lv-i lv-i-sm"><use :href="showAll ? '#i-chevron-up' : '#i-chevron-down'"/></svg>
        <span x-text="showAll ? 'Voir moins' : 'Voir plus (' + hiddenN + ')'"></span>
    </button>

    {{-- Fond tant que la vidéo n'est pas là --}}
    <div class="lv-poster" x-show="tiles===0" @if($live->thumbnail_url) style="background-image:url('{{ $live->thumbnail_url }}')" @endif>
        <div class="lv-poster-inner">
            <img src="{{ $live->user->avatar_url }}" class="lv-poster-avatar" alt="">
            <p class="font-bold text-lg">{{ $live->user->full_name }}</p>
            <p class="text-sm opacity-80" x-show="!ready">{{ __('Les lives ne sont pas encore disponibles (serveur vidéo non configuré).') }}</p>
            <p class="text-sm opacity-80" x-show="ready && status==='live' && connection!=='connected'">{{ __('Connexion au live…') }}</p>
            <p class="text-sm opacity-80" x-show="ready && status==='live' && connection==='connected'">{{ $isHost ? 'Autorisez la caméra pour démarrer.' : 'En attente du flux vidéo…' }}</p>
            <p class="text-sm opacity-80" x-show="status==='scheduled'">Live programmé{{ $live->scheduled_at ? ' pour le '.$live->scheduled_at->format('d/m à H:i') : '' }}.</p>
            @if($isHost)<button class="btn btn-primary mt-2" x-show="status==='scheduled'" @click="start()" data-no-tap><svg class="lv-i"><use href="#i-play"/></svg> {{ __('Démarrer maintenant') }}</button>@endif
            <p class="text-sm" x-show="error" x-cloak x-text="error" style="color:#fca5a5"></p>
        </div>
    </div>
    <div class="lv-shade-top"></div><div class="lv-shade-bottom"></div>
    @include('partials.live-lien')
    @include('partials.live-ecran')

    {{-- ═══ Barre du haut ═══ --}}
    <div class="lv-top" data-no-tap data-no-swipe>
        <div class="lv-host">
            <a href="{{ route('profile.show', $live->user->username) }}"><img src="{{ $live->user->avatar_url }}" class="lv-host-avatar" alt=""></a>
            <div class="lv-host-meta">
                <a href="{{ route('profile.show', $live->user->username) }}" class="lv-host-name">{{ $live->user->full_name }}</a>
                <span class="lv-host-sub"><svg class="lv-i lv-i-fill lv-i-sm lv-c-heart"><use href="#i-heart"/></svg> <span x-text="fmt(likes)"></span></span>
            </div>
            @unless($isHost)
            <button class="lv-follow" x-show="!following" @click.stop="follow()">{{ __('Suivre') }}</button>
            @endunless
        </div>
        <div class="lv-top-right">
            <button class="lv-gifters" x-show="topGifters.length" x-cloak @click.stop="panel='top'" title="{{ __('Meilleurs donateurs') }}">
                <template x-for="(g,i) in topGifters" :key="g.id"><img :src="g.avatar" :class="'lv-gifter lv-gifter-'+i" alt=""></template>
            </button>
            @if($isHost)<span class="lv-rec-chip" :class="{ warn: recState==='warn' }" x-show="recState==='rec' || recState==='warn'" x-cloak :title="recState==='warn' ? 'Réseau lent : l\'envoi de l\'enregistrement prend du retard' : 'Ce live est enregistré pour la rediffusion'"><i></i>{{ __('REC') }}</span>@endif
            <button type="button" class="lv-viewers" title="{{ __('Voir qui regarde') }}" data-no-tap @click.stop="basculerSpectateurs()" data-eye><svg class="lv-i lv-i-sm"><use href="#i-eye"/></svg> <span x-text="fmt(viewers)"></span></button>
            @if($isHost)
            <button class="lv-end-pill" x-show="status==='live'" x-cloak @click.stop="end()" aria-label="{{ __('Terminer le live') }}"><i></i>{{ __('Terminer') }}</button>
            <a href="{{ route('lives.index') }}" class="lv-icon-btn" x-show="status!=='live'" aria-label="{{ __('Fermer') }}"><svg class="lv-i"><use href="#i-x"/></svg></a>
            @else
            <button class="lv-icon-btn" @click.stop="panel='more'" aria-label="{{ __('Plus') }}"><svg class="lv-i"><use href="#i-dots"/></svg></button>
            <a href="{{ route('lives.index') }}" class="lv-icon-btn" aria-label="{{ __('Fermer') }}" @click="if (role==='guest' && !window.confirm(trad('Quitter le live ? Vous descendrez de la scène.'))) $event.preventDefault()"><svg class="lv-i"><use href="#i-x"/></svg></a>
            @endif
        </div>
    </div>
    @unless($isHost)
    <div class="lv-live-tag" x-show="status==='live'" x-cloak><span class="live-badge">{{ __('● EN DIRECT') }}</span></div>
    @else
    {{-- Statistiques en direct (hôte) --}}
    <div class="lv-stats" data-no-tap data-no-swipe x-show="status==='live'" x-cloak>
        <button type="button" class="lv-stat" title="{{ __('Voir qui regarde') }}" @click.stop="basculerSpectateurs()" data-eye><svg class="lv-i lv-i-sm"><use href="#i-eye"/></svg><b x-text="fmt(viewers)"></b><i>{{ __('Vues') }}</i></button>
        <span class="lv-stat" title="{{ __('J\'aime') }}"><svg class="lv-i lv-i-sm lv-i-fill lv-c-heart"><use href="#i-heart"/></svg><b x-text="fmt(likes)"></b><i>{{ __('J\'aime') }}</i></span>
        <span class="lv-stat" title="{{ __('Commentaires') }}"><svg class="lv-i lv-i-sm"><use href="#i-message"/></svg><b x-text="fmt(commentsCount)"></b><i>{{ __('Messages') }}</i></span>
        <span class="lv-stat" title="{{ __('Favoris') }}"><svg class="lv-i lv-i-sm lv-i-fill lv-c-star"><use href="#i-star"/></svg><b x-text="fmt(favorites)"></b><i>{{ __('Favoris') }}</i></span>
        <span class="lv-stat" title="{{ __('Cadeaux reçus (XOF)') }}"><svg class="lv-i lv-i-sm lv-c-gift"><use href="#i-gift"/></svg><b x-text="fmt(giftsTotal)"></b><i>{{ __('Cadeaux') }}</i></span>
    </div>
    @endunless

    {{-- Objectif --}}
    <div class="lv-goal" x-show="goal" x-cloak data-no-tap>
        <div class="lv-goal-bar"><i :style="'width:'+goalPct()+'%'"></i></div>
        <span class="lv-goal-text"><svg class="lv-i lv-i-sm"><use href="#i-target"/></svg> <span x-text="goal?.label || 'Objectif'"></span> · <span x-text="fmt(giftsTotal)"></span> / <span x-text="fmt(goal?.amount)"></span></span>
    </div>

    {{-- Duel --}}
    <div class="lv-battle" x-show="battle" x-cloak data-no-tap>
        <div class="lv-battle-clockline"><span class="lv-battle-clock" x-text="battleHeadline()" data-battle-clock></span></div>
        <div class="lv-battle-names">
            <template x-for="c in battleSides" :key="c.id"><span class="lv-battle-who" x-text="c.name + (c.wins ? ' ★' + c.wins : '')"></span></template>
        </div>
        <div class="lv-battle-bar" :data-n="battleSides.length">
            <template x-for="(c,i) in battleSides" :key="c.id"><i :class="'lv-b-'+i" :style="'width:'+battleSidePct(c)+'%'"></i></template>
        </div>
        <div class="lv-battle-scores">
            <template x-for="c in battleSides" :key="c.id"><b x-text="fmt(c.score)"></b></template>
        </div>
        <div class="lv-battle-result" x-show="battleResult()" x-text="battleResult()"></div>
    </div>

    {{-- Message épinglé --}}
    <div class="lv-pinned" :class="{ 'lv-pinned-low': battle }" x-show="pinned" x-cloak data-no-tap>
        <span><svg class="lv-i lv-i-sm"><use href="#i-pin"/></svg> <b x-text="pinned?.user.first_name"></b> <span x-text="pinned?.content"></span></span>
        <button x-show="canModerate" @click.stop="unpin()" aria-label="{{ __('Détacher') }}"><svg class="lv-i lv-i-sm"><use href="#i-x"/></svg></button>
    </div>

    {{-- Invitation à monter sur scène : une seule alerte, bien visible, un seul appui pour entrer --}}
    <div class="lv-invite-wrap" x-show="invite && invite.status==='invited' && !isHost" x-cloak data-no-tap data-no-swipe data-invite-alert>
        <div class="lv-invite-card" @click.stop>
            <img src="{{ $live->user->avatar_url }}" class="lv-invite-avatar" alt="">
            <b class="lv-invite-title">{{ __(':name vous invite sur scène', ['name' => $live->user->full_name]) }}</b>
            <p class="lv-invite-sub">{{ __('Un seul appui et vous prenez votre place dans le live. Votre caméra et votre micro vous seront demandés.') }}</p>
            <button class="btn btn-primary w-full" @click.stop="acceptInvite()" data-invite-accept><svg class="lv-i"><use href="#i-mic"/></svg> {{ __('Accepter et rejoindre') }}</button>
            <button class="btn btn-ghost w-full" @click.stop="declineInvite()">{{ __('Plus tard') }}</button>
        </div>
    </div>

    {{-- ═══ Bas : cadeaux reçus + discussion ═══ --}}
    <div class="lv-bottom-left">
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
                <div class="lv-msg" :class="{ 'lv-msg-notice': m.kind!=='msg', 'lv-msg-gift': m.kind==='gift', 'lv-msg-goal': m.kind==='goal' }" @click="if (canModerate) { $event.stopPropagation(); openMod(m); }">
                    <template x-if="m.kind==='msg'">
                        <span>
                            <span class="lv-lvl" x-show="m.level>0" :data-l="m.level" x-text="'Nv '+m.level"></span>
                            <span class="lv-role" x-show="m.is_host">{{ __('Hôte') }}</span><span class="lv-role lv-role-mod" x-show="m.is_mod"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
                            <b class="lv-name" x-text="m.user.name"></b> <span x-text="m.content"></span>
                        </span>
                    </template>
                    <template x-if="m.kind!=='msg'"><span x-text="m.text"></span></template>
                </div>
            </template>
        </div>
        {{-- Boutique en direct : l'article mis en avant par l'hôte --}}
        <div class="lv-shop" x-show="product && !productHidden" x-cloak data-no-tap @click.stop>
            <img :src="product?.image || '/images/default-page.svg'" alt="" class="lv-shop-img">
            <div class="lv-shop-txt">
                <span class="lv-shop-title" x-text="product?.title"></span>
                <span class="lv-shop-price" x-text="money(product?.price, product?.currency)"></span>
            </div>
            <a :href="product?.url" class="lv-shop-buy" target="_blank" rel="noopener">{{ __('Acheter') }}</a>
            <button class="lv-shop-x" @click.stop="productHidden = true" aria-label="{{ __('Masquer l\'article') }}"><svg class="lv-i lv-i-sm"><use href="#i-x"/></svg></button>
        </div>
    </div>

    {{-- Combo : renvoyer le même cadeau --}}
    <div class="lv-combo-wrap" x-show="comboLeft>0 && lastGift && status==='live'" x-cloak data-no-tap>
        <button class="lv-combo" @click.stop="resendGift()" data-combo>
            <span x-text="gifts[lastGift?.key]?.emoji"></span><small>×<span x-text="lastGift?.qty"></span></small><i>{{ __('Combo') }}</i>
        </button>
        {{-- Bande de progression : ce qui est déjà offert dans la rafale, et le temps qu'il reste pour continuer --}}
        <div class="lv-combo-bar" data-combo-bar><i :style="'width:'+Math.round(comboLeft/6*100)+'%'"></i></div>
        <b class="lv-combo-total" x-text="'×'+comboTotal"></b>
    </div>

    {{-- ═══ Colonne d'actions (à droite, façon TikTok) ═══ --}}
    <div class="lv-rail" data-no-tap data-no-swipe x-show="status==='live'" x-cloak>
        @if($isHost)
        <button class="lv-rb" :class="{ off: !micOn }" x-show="room" @click.stop="toggleMic()" aria-label="{{ __('Micro') }}"><span class="lv-rb-ic"><svg class="lv-i"><use :href="micOn ? '#i-mic' : '#i-mic-off'"/></svg></span><em x-text="micOn ? trad('Micro') : 'Coupé'"></em></button>
        <button type="button" class="lv-rb" :class="{ on: panel==='mixer' }" x-show="room" @click.stop="openMixer()" aria-label="{{ __('Mixeur de son') }}" data-mixer-btn><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-volume"/></svg></span><em>{{ __('Son') }}</em></button>
        <button class="lv-rb" :class="{ off: !camOn }" x-show="room" @click.stop="toggleCam()" aria-label="{{ __('Caméra') }}"><span class="lv-rb-ic"><svg class="lv-i"><use :href="camOn ? '#i-video' : '#i-video-off'"/></svg></span><em x-text="camOn ? trad('Caméra') : 'Coupée'"></em></button>
        <button type="button" class="lv-rb" :class="{ on: ecran || ecranNatif }" x-show="room" @click.stop="panel='ecran'; ecranPreparer()" aria-label="{{ __('Partager votre écran') }}" data-screen-btn><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-screen"/></svg></span><em>{{ __('Écran') }}</em></button>
        <button type="button" class="lv-rb" :class="{ on: !!lien }" x-show="room" @click.stop="panel='lien'" aria-label="{{ __('Diffuser un lien') }}" data-lien-btn><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-link"/></svg></span><em>{{ __('Lien') }}</em></button>
        <button type="button" class="lv-rb" :class="{ 'lv-rb-rec': recWanted }" x-show="room" @click.stop="toggleRecord()" :disabled="recToggling" :aria-pressed="recWanted" aria-label="{{ __('Enregistrer le live') }}" data-record-btn><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-record"/></svg></span><em x-text="recWanted ? trad('Arrêter') : trad('Enregistrer')"></em></button>
        <button class="lv-rb" :class="{ on: panel==='layouts' }" @click.stop="panel='layouts'" aria-label="{{ __('Affichage du live et places des invités') }}" data-layouts-btn><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-layout"/></svg></span><em>{{ __('Affichage') }}</em></button>
        <button class="lv-rb" x-show="status==='live'" @click.stop="openGuests()" aria-label="{{ __('Inviter sur scène') }}" data-invite-btn><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-users"/></svg><b class="lv-badge" x-show="requests.length" x-text="requests.length"></b></span><em>{{ __('Inviter') }}</em></button>
        <button type="button" class="lv-rb" :class="{ on: studio.visual || studio.audio }" x-show="room" @click.stop="panel='studio'" aria-label="{{ __('Studio : arrière-plan, son et vidéo') }}" data-studio-btn><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-studio"/></svg></span><em>{{ __('Studio') }}</em></button>
        <button class="lv-rb" x-show="slotN > 1 || lien || ecran || ecranNatif" x-cloak :class="{ on: railOpen }" @click.stop="railOpen=!railOpen" aria-label="{{ __('Plus d\'outils') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-sliders"/></svg></span><em x-text="railOpen ? 'Moins' : 'Outils'"></em></button>
        <div class="lv-rail-sec" x-show="railOpen || (slotN <= 1 && !lien && !ecran && !ecranNatif)">
        <button class="lv-rb" x-show="room" @click.stop="flipCamera()" aria-label="{{ __('Retourner la caméra') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-flip-cam"/></svg></span><em>{{ __('Retourner') }}</em></button>
        <button type="button" class="lv-rb" :class="{ on: dual }" x-show="canDual && cam" @click.stop="toggleDual()" aria-label="{{ __('Utiliser les deux caméras') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-dual-cam"/></svg></span><em x-text="dual ? 'Solo' : '2 caméras'"></em></button>
        <button type="button" class="lv-rb" x-show="dual && cam" x-cloak @click.stop="swapCams()" aria-label="{{ __('Échanger les deux caméras') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-flip-cam"/></svg></span><em>{{ __('Échanger') }}</em></button>
        <button class="lv-rb" :class="{ on: mirror }" x-show="cam" @click.stop="toggleMirror()" aria-label="{{ __('Miroir') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-mirror"/></svg></span><em>{{ __('Miroir') }}</em></button>
        <button class="lv-rb" :class="{ on: zoomOpen || zoom>1.01 }" x-show="cam" @click.stop="zoomOpen=!zoomOpen" aria-label="{{ __('Zoom') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-zoom"/></svg></span><em x-text="zoom>1.01 ? zoom.toFixed(1)+'×' : trad('Zoom')"></em></button>
        <button class="lv-rb" x-show="room" @click.stop="panel='filters'" aria-label="{{ __('Filtres') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-sparkles"/></svg></span><em>{{ __('Filtres') }}</em></button>
        <button class="lv-rb" @click.stop="openGifts()" aria-label="{{ __('Offrir un cadeau à un spectateur') }}"><span class="lv-rb-ic lv-rb-gift"><svg class="lv-i"><use href="#i-gift"/></svg></span><em>{{ __('Cadeau') }}</em></button>
        <button class="lv-rb" @click.stop="panel='more'" aria-label="{{ __('Plus d\'options') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-sliders"/></svg></span><em>{{ __('Options') }}</em></button>
        </div>
        @else
        <button class="lv-rb" x-show="canModerate" x-cloak @click.stop="openGuests()" aria-label="{{ __('Gérer les invités') }}" data-invite-btn><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-users"/></svg><b class="lv-badge" x-show="requests.length" x-text="requests.length"></b></span><em>{{ __('Invités') }}</em></button>
        <button class="lv-rb" x-show="role!=='guest'" :class="{ on: isFavorite }" @click.stop="toggleFavorite()" aria-label="{{ __('Mettre en favori') }}"><span class="lv-rb-ic"><svg class="lv-i" :class="{ 'lv-i-fill lv-c-star': isFavorite }"><use href="#i-star"/></svg></span><em x-text="favorites>0 ? fmt(favorites) : trad('Favori')"></em></button>
        <button class="lv-rb" x-show="role!=='guest'" @click.stop="share()" aria-label="{{ __('Partager') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-share"/></svg></span><em>{{ __('Partager') }}</em></button>
        <button class="lv-rb" @click.stop="openGifts()" aria-label="{{ __('Offrir un cadeau') }}"><span class="lv-rb-ic lv-rb-gift"><svg class="lv-i"><use href="#i-gift"/></svg></span><em>{{ __('Cadeau') }}</em></button>
        <button class="lv-rb lv-rb-like" data-hold-like aria-label="{{ __('Envoyer des cœurs (maintenez pour en envoyer plus)') }}"><span class="lv-rb-ic"><svg class="lv-i lv-i-fill"><use href="#i-heart"/></svg></span><em x-text="fmt(likes)"></em></button>
        @endif
    </div>

    {{-- Zoom (hôte) --}}
    @if($isHost)
    <div class="lv-zoombar" data-no-tap data-no-swipe x-show="zoomOpen && cam" x-cloak>
        <template x-for="z in [1,2,3,5]" :key="z"><button :class="{ on: Math.abs(zoom - z) < 0.15 }" @click.stop="setZoom(z)" x-text="z+'×'"></button></template>
        <input type="range" min="1" max="5" step="0.05" :value="zoom" @input="setZoom($event.target.value)" aria-label="{{ __('Niveau de zoom') }}">
    </div>
    <div class="lv-zoom-ind" x-show="zoomFlash" x-transition.opacity x-cloak x-text="zoom.toFixed(1)+'×'"></div>
    @endif

    {{-- ═══ Barre du bas : discussion ═══ --}}
    <div class="lv-actions" data-no-tap data-no-swipe>
        @if($isHost)
        {{-- Match : visible dès que quelqu'un est monté sur scène --}}
        <button type="button" class="lv-joinpill" x-show="status==='live' && guests.some(g=>g.status==='joined')" x-cloak @click.stop="panel='battle'" data-match-btn><svg class="lv-i lv-i-sm"><use href="#i-swords"/></svg> <span x-text="battle?.status==='active' ? trad('Gérer le match') : trad('Match')"></span></button>
        {{-- Studio : commandes rapides tant qu'un son ou une vidéo est chargé --}}
        <div class="lv-media-bar" x-show="status==='live' && (studio.audio || studio.visual?.kind==='video')" x-cloak data-media-bar>
            <button type="button" class="lv-chip" @click.stop="media.toggle(studio.audio ? 'audio' : 'visual')" :aria-label="(studio.audio || studio.visual)?.playing ? trad('Pause') : trad('Lecture')" data-media-play><svg class="lv-i lv-i-sm"><use :href="(studio.audio || studio.visual)?.playing ? '#i-pause' : '#i-play'"/></svg> <span x-text="(studio.audio || studio.visual)?.playing ? trad('Pause') : trad('Lecture')"></span></button>
            <button type="button" class="lv-chip" x-show="studio.visual?.kind==='video' && studio.visual?.from==='studio'" @click.stop="media.set('visual','sound',!studio.visual?.sound)" data-media-sound><svg class="lv-i lv-i-sm"><use :href="studio.visual?.sound ? '#i-volume' : '#i-volume-x'"/></svg> <span x-text="studio.visual?.sound ? trad('Son de la vidéo') : trad('Vidéo sans son')"></span></button>
            <button type="button" class="lv-chip" @click.stop="panel='studio'" aria-label="{{ __('Studio') }}" data-media-open><svg class="lv-i lv-i-sm"><use href="#i-studio"/></svg></button>
        </div>
        @endif
        @unless($isHost)
        <button type="button" class="lv-joinpill" x-show="canAskToJoin" x-cloak :disabled="reqBusy" @click.stop="askToJoin()" data-join-pill><svg class="lv-i lv-i-sm"><use href="#i-users"/></svg> {{ __('Demander à rejoindre le live') }}</button>
        <button type="button" class="lv-joinpill wait" x-show="invite && invite.status==='requested' && role==='viewer'" x-cloak @click.stop="cancelRequest()"><svg class="lv-i lv-i-sm"><use href="#i-x"/></svg> {{ __('Demande envoyée · annuler') }}</button>
        @endunless
        <template x-if="status==='live'">
            <div class="lv-actions-row">
                <form class="lv-input-wrap" @submit.prevent="send()" x-show="allowComments">
                    <input x-model="chatInput" class="lv-input" maxlength="500" autocomplete="off" enterkeyhint="send"
                        :placeholder="muted ? 'Vous êtes réduit au silence' : (slowLeft()>0 ? 'Mode lent : '+slowLeft()+' s' : (slowMode ? 'Dire quelque chose… (mode lent '+slowMode+' s)' : 'Dire quelque chose…'))" :disabled="muted">
                    <button class="lv-send-ic" type="submit" x-show="chatInput.trim()" x-cloak aria-label="{{ __('Envoyer') }}"><svg class="lv-i"><use href="#i-send"/></svg></button>
                </form>
                <p class="lv-input-off" x-show="!allowComments">{{ __('Commentaires désactivés') }}</p>
            </div>
        </template>
        <div class="lv-actions-row" x-show="status==='scheduled' && {{ $isHost ? 'true' : 'false' }}"><button class="btn btn-ghost" @click.stop="panel='settings'"><svg class="lv-i"><use href="#i-sliders"/></svg> {{ __('Réglages') }}</button></div>
        @unless($isHost)
        <div class="lv-guestbar" x-show="room && role==='guest'" x-cloak data-stage-tools>
            <button type="button" class="lv-gb" :class="{ off: !micOn }" @click.stop="toggleMic()" :aria-pressed="micOn" data-guest-mic><span class="lv-gb-ic"><svg class="lv-i"><use :href="micOn ? '#i-mic' : '#i-mic-off'"/></svg></span><em x-text="micOn ? trad('Micro') : trad('Coupé')"></em></button>
            <button type="button" class="lv-gb" :class="{ off: !camOn }" @click.stop="toggleCam()" :aria-pressed="camOn" data-guest-cam><span class="lv-gb-ic"><svg class="lv-i"><use :href="camOn ? '#i-video' : '#i-video-off'"/></svg></span><em x-text="camOn ? trad('Caméra') : trad('Sans image')"></em></button>
            <button type="button" class="lv-gb" @click.stop="flipCamera()" :disabled="!camOn" data-guest-flip><span class="lv-gb-ic"><svg class="lv-i"><use href="#i-flip-cam"/></svg></span><em>{{ __('Retourner') }}</em></button>
            <button type="button" class="lv-gb" @click.stop="entendre()" data-guest-son><span class="lv-gb-ic"><svg class="lv-i"><use href="#i-volume"/></svg></span><em>{{ __('Son') }}</em></button>
            <button type="button" class="lv-gb lv-gb-quit" @click.stop="leaveStage()" data-guest-leave><span class="lv-gb-ic"><svg class="lv-i"><use href="#i-x"/></svg></span><em>{{ __('Descendre') }}</em></button>
        </div>
        @endunless
    </div>

    {{-- Son bloqué par le navigateur --}}
    <button x-show="audioBlocked" x-cloak @click.stop="enableAudio()" class="lv-audio" data-no-tap><svg class="lv-i"><use href="#i-volume"/></svg> {{ __('Touchez pour entendre le son') }}</button>

    {{-- Navigation (glisser) --}}
    @unless($isHost)
    <button class="lv-nav lv-nav-up" @click.stop="go('prev')" data-no-tap aria-label="{{ __('Live précédent') }}"><svg class="lv-i"><use href="#i-chevron-up"/></svg></button>
    <button class="lv-nav lv-nav-down" @click.stop="go('next')" data-no-tap aria-label="{{ __('Live suivant') }}"><svg class="lv-i"><use href="#i-chevron-down"/></svg></button>
    @endunless

    {{-- Effets --}}
    <div x-ref="hearts" class="lv-fx"></div>
    <canvas x-ref="fx" class="lv-confetti"></canvas>

    {{-- Gros cadeau plein écran --}}
    <div class="lv-big" x-show="big" x-cloak>
        <div class="lv-big-rays"></div>
        <div class="lv-big-emoji" x-text="big?.emoji"></div>
        <div class="lv-big-banner"><img :src="big?.sender.avatar" alt=""><span><b x-text="big?.sender.name"></b> {{ __('offre') }} <b x-text="big?.label"></b><template x-if="big && big.quantity>1"><span x-text="' ×'+big.quantity"></span></template></span></div>
    </div>

    {{-- Qui regarde : liste verticale à droite, ouverte et refermée par l'œil --}}
    <div class="lv-watchers" x-show="spectateurs !== null" x-cloak x-transition data-no-tap data-no-swipe @click.stop data-watchers>
        <div class="lv-watchers-head"><b>{{ __('Spectateurs') }}</b><button type="button" @click="basculerSpectateurs()" aria-label="{{ __('Fermer') }}">×</button></div>
        <input type="search" class="lv-find lv-find-watch" x-model="watchQuery" x-show="(spectateurs || []).length > 4" placeholder="{{ __('Chercher…') }}" aria-label="{{ __('Chercher…') }}" autocomplete="off" data-find-watcher>
        <div class="lv-watchers-list">
            <template x-for="v in spectateursVisibles" :key="v.id">
                <div class="lv-watcher-row">
                    <button type="button" class="lv-watcher" @click="inviterSpectateur(v)">
                        <img :src="v.avatar" alt=""><span x-text="v.name"></span>
                    </button>
                    @if($isHost)<button type="button" class="lv-watcher-gift" @click="offrirA(v.id)" aria-label="{{ __('Offrir un cadeau') }}" data-watcher-gift><svg class="lv-i lv-i-sm"><use href="#i-gift"/></svg></button>@endif
                </div>
            </template>
            <p class="lv-watchers-note" x-show="spectateurs && !spectateurs.length">{{ __('Personne pour le moment') }}</p>
            <p class="lv-watchers-note" x-show="spectateurs && spectateurs.length && viewers > spectateurs.length" x-text="'+ ' + (viewers - (spectateurs || []).length)"></p>
        </div>
    </div>

    {{-- Fin du live (spectateurs) --}}
    <div class="lv-end" x-show="status==='ended' && !isHost && panel!=='summary'" x-cloak data-no-tap>
        <img src="{{ $live->user->avatar_url }}" class="lv-poster-avatar" alt="">
        <h2>{{ __('Le live est terminé') }}</h2>
        <p class="opacity-80">{{ $live->user->full_name }} a terminé son direct.</p>
        <p class="text-sm opacity-70 inline-flex items-center gap-2"><svg class="lv-i lv-i-sm"><use href="#i-eye"/></svg><span x-text="fmt(viewers)"></span> <svg class="lv-i lv-i-sm lv-i-fill lv-c-heart"><use href="#i-heart"/></svg><span x-text="fmt(likes)"></span></p>
        <div class="flex gap-2 mt-3">
            <button class="btn btn-primary" x-show="!following" @click.stop="follow()">{{ __('Suivre') }}</button>
            <button class="btn btn-ghost" @click.stop="go('next')">{{ __('Autres lives') }}</button>
            <a href="{{ route('lives.index') }}" class="btn btn-ghost">{{ __('Fermer') }}</a>
        </div>
    </div>

    {{-- ═══ Panneaux (feuilles du bas) ═══ --}}
    <div class="lv-backdrop" x-show="panel" x-cloak @click.stop="if(panel!=='summary') panel=null" data-no-tap data-no-swipe></div>

    {{-- Cadeaux --}}
    <div class="lv-sheet" x-show="panel==='gifts'" x-cloak data-no-tap data-no-swipe @click.stop>
        <div class="lv-sheet-head"><b x-text="isHost ? trad('Offrir un cadeau à un spectateur') : trad('Offrir un cadeau')"></b><span class="lv-soldes"><span class="lv-balance" data-mon-argent>{{ __('Mon argent') }} <b x-text="fmt(balance - dotation)"></b></span><span class="lv-balance lv-balance-dot" x-show="dotation > 0" x-cloak data-dotation>🎁 {{ __('Dotation') }} <b x-text="fmt(dotation)"></b></span></span></div>
        <p class="lv-dot-note" x-show="dotation > 0" x-cloak>{{ __('Votre dotation est utilisée en premier : le cadeau arrive comme dotation chez la personne.') }}</p>
        @if($isHost)
        <div class="lv-audience" data-no-swipe>
            <input type="search" class="lv-find" x-model="audienceQuery" x-show="audience.length > 1" placeholder="{{ __('Chercher une personne présente…') }}" aria-label="{{ __('Chercher une personne présente…') }}" autocomplete="off" data-find-audience>
            <p class="lv-audience-t" x-text="audience.length ? trad('Offrir à…') + ' (' + audience.length + ')' : trad('Personne d\'autre n\'est dans votre live pour le moment.')"></p>
            <div class="lv-audience-row">
                <template x-for="a in audienceVisible" :key="a.id">
                    <button type="button" class="lv-aud" :class="{ on: giftToUser===a.id }" @click="giftToUser=a.id"><img :src="a.avatar" alt=""><span x-text="a.name"></span><i x-show="a.scene">{{ __('Sur scène') }}</i></button>
                </template>
            </div>
            <p class="lv-audience-t" x-show="audience.length && !audienceVisible.length">{{ __('Aucun nom ne correspond.') }}</p>
        </div>
        @endif
        <div class="lv-battle-to" x-show="!{{ $isHost ? 'true' : 'false' }} && battle && battle.status==='active'">
            <template x-for="c in battleSides" :key="c.id">
                <button :class="{ on: giftSide===c.id }" @click="giftSide=c.id; giftTo = c.id===battle?.host.id ? 'host' : 'opponent'" x-text="trad('Pour ')+c.name"></button>
            </template>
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
            <button class="btn btn-primary lv-send" :disabled="sending || !selGift" @click="sendGift()">{{ __('Envoyer ·') }} <span x-text="fmt(giftTotal())"></span> {{ __('XOF') }}</button>
        </div>
    </div>

    {{-- Solde insuffisant --}}
    <div class="lv-sheet" x-show="panel==='topup'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>{{ __('Solde insuffisant') }}</b></div>
        <p class="p-4 text-sm">{{ __('Rechargez votre portefeuille Attasa Pay (Mobile Money) pour offrir des cadeaux.') }}</p>
        <div class="p-4 pt-0 flex gap-2"><a href="{{ route('wallet.index') }}" class="btn btn-primary flex-1" target="_blank">{{ __('Recharger mon portefeuille') }}</a><button class="btn btn-ghost" @click="panel=null">{{ __('Plus tard') }}</button></div>
    </div>

    {{-- Meilleurs donateurs --}}
    <div class="lv-sheet" x-show="panel==='top'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b><svg class="lv-i lv-i-sm lv-c-star"><use href="#i-trophy"/></svg> {{ __('Meilleurs donateurs') }}</b></div>
        <div class="p-3 space-y-2">
            <template x-for="(g,i) in topGifters" :key="g.id"><div class="lv-row"><span class="lv-rank" x-text="i+1"></span><img :src="g.avatar" class="lv-row-avatar" alt=""><span class="flex-1" x-text="g.name"></span><b x-text="fmt(g.total)+' XOF'"></b></div></template>
            <p class="text-sm opacity-70" x-show="!topGifters.length">{{ __('Soyez le premier à offrir un cadeau !') }}</p>
        </div>
    </div>

    {{-- Boutique en direct (hôte) : choisir l'article mis en avant --}}
    @if($isHost)
    <div class="lv-sheet" x-show="panel==='shop'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b><svg class="lv-i lv-i-sm"><use href="#i-bag"/></svg> {{ __('Vendre pendant le live') }}</b></div>
        <div class="p-3 space-y-2" style="max-height:60vh;overflow:auto">
            <p class="text-sm opacity-80">{{ __('Mettez un de vos articles du Marketplace en avant : il s\'affiche à tous les spectateurs avec un bouton « Acheter ».') }}</p>
            <button class="btn btn-ghost btn-sm w-full" x-show="product" @click="setProduct(null)" :disabled="productBusy" data-shop-clear>{{ __('Retirer l\'article en avant') }}</button>
            <template x-for="a in sellable" :key="a.id">
                <button class="lv-row w-full text-left" @click="setProduct(a.id)" :disabled="productBusy" data-shop-pick>
                    <img :src="a.image || '/images/default-page.svg'" class="lv-row-avatar" style="border-radius:.4rem" alt="">
                    <span class="flex-1 truncate" x-text="a.title"></span>
                    <b x-text="money(a.price, a.currency)"></b>
                </button>
            </template>
            <p class="text-sm opacity-70" x-show="sellableLoaded && !sellable.length">
                {{ __('Vous n\'avez aucun article en vente.') }} <a href="{{ route('marketplace.create') }}" class="underline">{{ __('Publier une annonce') }}</a>
            </p>
        </div>
    </div>
    @endif

    {{-- Partager votre écran (hôte) --}}
    @if($isHost)
    <div class="lv-sheet" x-show="panel==='ecran'" x-cloak data-no-tap data-no-swipe @click.stop data-ecran-panneau>
        <div class="lv-sheet-head"><b class="inline-flex items-center gap-2"><svg class="lv-i lv-i-sm"><use href="#i-screen"/></svg> {{ __('Partager votre écran') }}</b></div>
        <div class="p-3 space-y-2">
            <div class="space-y-2" x-show="ecranNatif">
                <button type="button" class="btn btn-primary w-full" @click="ecranArreterApp(); panel=null">{{ __('Arrêter le partage') }}</button>
            </div>
            <div class="space-y-2" x-show="ecran">
                    <button type="button" class="btn btn-ghost w-full" @click="ecranSonBascule()" x-text="ecranMuet || !ecranAvecSon ? trad('Remettre le son de l\'application') : trad('Couper le son de l\'application')"></button>
                    <button type="button" class="btn btn-primary w-full" @click="ecranArreter(); panel=null">{{ __('Arrêter le partage') }}</button>
                </div>
            <div class="space-y-2" x-show="!ecran && !ecranNatif && ecranMode()==='ordinateur'">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="ecranSon" data-ecran-option-son> {{ __('Avec le son de l\'application') }}</label>
                    <button type="button" class="btn btn-primary w-full" :disabled="ecranBusy" @click="ecranDemarrer()" data-ecran-demarrer>{{ __('Choisir ce que je montre') }}</button>
                    <p class="text-sm opacity-80">{{ __('Choisissez une fenêtre, un onglet ou tout l\'écran, puis lancez votre contenu. Pour le son, prenez un onglet du navigateur, ou tout l\'écran sous Windows. Mettez des écouteurs pour éviter l\'écho.') }}</p>
                </div>
            <div class="space-y-2" x-show="!ecran && !ecranNatif && ecranMode()==='android'">@include('partials.live-ecran-android')</div>
            <p class="text-sm" x-show="!ecran && !ecranNatif && ecranMode()==='aucun'">{{ __('Cet appareil ne permet pas de partager l\'écran. Faites-le depuis un téléphone Android ou un ordinateur, ou diffusez un lien.') }}</p>
        </div>
    </div>
    @endif

    {{-- Diffuser un lien (hôte) --}}
    @if($isHost)
    <div class="lv-sheet" x-show="panel==='lien'" x-cloak data-no-tap data-no-swipe @click.stop data-lien-panneau>
        <div class="lv-sheet-head"><b class="inline-flex items-center gap-2"><svg class="lv-i lv-i-sm"><use href="#i-link"/></svg> {{ __('Diffuser un lien') }}</b></div>
        <form class="p-3 space-y-2" @submit.prevent="lienDiffuser()">
            <div class="flex gap-2">
                <input type="text" class="input flex-1" x-model="lienSaisie" inputmode="url" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="{{ __('Collez le lien ici (https://…)') }}" aria-label="{{ __('Lien à diffuser') }}" data-lien-champ>
                <button type="button" class="btn btn-ghost" @click="lienColler()">{{ __('Coller') }}</button>
            </div>
            <button type="submit" class="btn btn-primary w-full" :disabled="lienBusy || !lienSaisie.trim()" data-lien-diffuser><span x-text="lienBusy ? trad('Lecture du lien…') : trad('Diffuser dans le live')"></span></button>
            <button type="button" class="btn btn-ghost w-full" x-show="lien" @click="lienRetirer()">{{ __('Arrêter la diffusion en cours') }}</button>
            <p class="text-sm opacity-80">{{ __('YouTube, Facebook, TikTok, Instagram, Vimeo, vidéos, musique, pages web… Vos spectateurs le voient dans le live, avec les commentaires et les cadeaux en dessous.') }}</p>
            <p class="text-sm opacity-70">{{ __('Ne diffusez que des contenus que vous avez le droit de montrer. Avec des écouteurs, votre voix reste nette.') }}</p>
        </form>
    </div>
    @endif

    {{-- Plus --}}
    <div class="lv-sheet" x-show="panel==='more'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>{{ __('Options') }}</b></div>
        <div class="lv-menu">
            @if($isHost)
            <button @click="openGuests()"><svg class="lv-i"><use href="#i-users"/></svg> {{ __('Inviter sur scène et disposition') }}</button>
            <button x-show="guests.some(g=>g.status==='joined')" @click="panel='battle'"><svg class="lv-i"><use href="#i-swords"/></svg> {{ __('Lancer un match de cadeaux (2 ou 4)') }}</button>
            <button @click="panel='settings'"><svg class="lv-i"><use href="#i-sliders"/></svg> {{ __('Réglages du live') }}</button>
            <button @click="panel='shop'; loadSellable()"><svg class="lv-i"><use href="#i-bag"/></svg> {{ __('Vendre un article pendant le live') }}</button>
            <button x-show="status==='live'" @click="panel='ecran'; ecranPreparer()"><svg class="lv-i"><use href="#i-screen"/></svg> {{ __('Partager votre écran') }}</button>
            <button x-show="status==='live'" @click="panel='lien'"><svg class="lv-i"><use href="#i-link"/></svg> {{ __('Diffuser un lien (YouTube, Facebook…)') }}</button>
            @endif
            @unless($isHost)
            <button x-show="role==='guest'" @click="toggleFavorite(); panel=null"><svg class="lv-i"><use href="#i-star"/></svg> <span x-text="isFavorite ? trad('Retirer des favoris') : trad('Mettre en favori')"></span></button>
            <button x-show="role==='guest'" @click="openMixer()" data-mixer-btn><svg class="lv-i"><use href="#i-sliders"/></svg> {{ __('Réglages de mon micro') }}</button>
            @endunless
            <button @click="share(); panel=null"><svg class="lv-i"><use href="#i-share"/></svg> {{ __('Partager le live') }}</button>
            <button @click="uiHidden=!uiHidden; panel=null"><svg class="lv-i"><use :href="uiHidden ? '#i-eye' : '#i-eye-off'"/></svg> <span x-text="uiHidden ? 'Afficher l\'interface' : 'Masquer l\'interface'"></span></button>
            @unless($isHost)<button @click="report()"><svg class="lv-i"><use href="#i-flag"/></svg> {{ __('Signaler ce live') }}</button>@endunless
            <a href="{{ route('lives.index') }}"><svg class="lv-i"><use href="#i-arrow-left"/></svg> {{ __('Tous les lives') }}</a>
        </div>
    </div>

    {{-- Appui long sur un cadre : désigner, couper, retirer (hôte et modérateurs) --}}
    <div class="lv-sheet" x-show="panel==='tile' && tileMenu" x-cloak data-no-tap data-no-swipe @click.stop data-tile-menu>
        <div class="lv-sheet-head"><b x-text="tileMenu?.name"></b><small class="opacity-70" x-text="tileMenu?.isHostTile ? 'Hôte du live' : (tileMenu?.isMod ? 'Modérateur' : 'Invité sur scène')"></small></div>
        <div class="lv-menu">
            <button x-show="isHost && !tileMenu?.isHostTile" @click="offrirA(tileMenu.id)" data-tile-gift><svg class="lv-i"><use href="#i-gift"/></svg> {{ __('Offrir un cadeau') }}</button>
            <button x-show="isHost" @click="tileDo('focus')" data-tile-focus><svg class="lv-i"><use href="#i-eye"/></svg> <span x-text="tileMenu?.isFocus ? 'Retirer du grand format' : 'Mettre en grand format'"></span></button>
            <button x-show="tileMenu?.onStage && (isHost || !tileMenu?.isMod)" @click="tileDo('mic')" data-tile-mic><svg class="lv-i"><use :href="tileMenu?.micLocked ? '#i-mic' : '#i-mic-off'"/></svg> <span x-text="tileMenu?.micLocked ? 'Autoriser son micro' : 'Couper son micro'"></span></button>
            <button x-show="tileMenu?.onStage && (isHost || !tileMenu?.isMod)" @click="tileDo('cam')" data-tile-cam><svg class="lv-i"><use :href="tileMenu?.camLocked ? '#i-video' : '#i-video-off'"/></svg> <span x-text="tileMenu?.camLocked ? 'Autoriser sa caméra' : 'Couper sa caméra'"></span></button>
            <button x-show="isHost && !tileMenu?.isHostTile" @click="tileDo('moderator')" data-tile-mod><svg class="lv-i"><use href="#i-shield"/></svg> <span x-text="tileMenu?.isMod ? 'Retirer des modérateurs' : 'Nommer modérateur'"></span></button>
            <button class="lv-danger" x-show="!tileMenu?.isHostTile && (isHost || !tileMenu?.isMod)" @click="tileDo('remove')" data-tile-remove><svg class="lv-i"><use href="#i-ban"/></svg> {{ __('Retirer de la scène') }}</button>
        </div>
    </div>

    {{-- Modération d'un message --}}
    <div class="lv-sheet" x-show="panel==='mod'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b x-text="modTarget?.user.name"></b><small class="opacity-70" x-text="modTarget?.content"></small></div>
        <div class="lv-menu">
            @if($isHost)<button @click="giftToMessageAuthor()"><svg class="lv-i"><use href="#i-gift"/></svg> {{ __('Offrir un cadeau à cette personne') }}</button>@endif
            <button @click="modDo('pin')"><svg class="lv-i"><use href="#i-pin"/></svg> {{ __('Épingler ce message') }}</button>
            <button @click="modDo('delete')"><svg class="lv-i"><use href="#i-trash"/></svg> {{ __('Supprimer le message') }}</button>
            <button @click="modDo('mute')"><svg class="lv-i"><use href="#i-volume-x"/></svg> {{ __('Réduire au silence (10 min)') }}</button>
            <button class="lv-danger" @click="modDo('kick')"><svg class="lv-i"><use href="#i-ban"/></svg> {{ __('Retirer du live') }}</button>
            @if($isHost)<button @click="modDo('moderator')"><svg class="lv-i"><use href="#i-shield"/></svg> <span x-text="modTarget?.is_mod ? 'Retirer des modérateurs' : 'Nommer modérateur'"></span></button>@endif
        </div>
    </div>

    {{-- Mixeur de son : ce que le micro capte, à quel volume, et le son du studio --}}
    <div class="lv-sheet" x-show="panel==='mixer'" x-cloak data-no-tap data-no-swipe @click.stop data-mixer-sheet>
        <div class="lv-sheet-head"><b>{{ __('Mixeur de son') }}</b><small class="opacity-70">{{ __('Les barres bougent quand le son part vers le live.') }}</small></div>
        <div class="p-3 space-y-3">
            <div class="lv-media">
                <div class="lv-row"><svg class="lv-i lv-i-sm"><use :href="micOn ? '#i-mic' : '#i-mic-off'"/></svg><span class="flex-1">{{ __('Mon micro') }}</span><button type="button" class="lv-chip" :class="{ on: micOn }" @click="toggleMic()" :aria-pressed="micOn" data-mixer-mic x-text="micOn ? trad('Ouvert') : trad('Coupé')"></button></div>
                <div class="lv-meter" data-meter-mic><i :style="'width:'+Math.round(levels.mic*100)+'%'"></i></div>
                <label class="lv-vol"><svg class="lv-i lv-i-sm"><use href="#i-volume"/></svg><input type="range" min="0" max="2" step="0.05" :value="micVolume" @input="setMicVolume($event.target.value)" aria-label="{{ __('Volume du micro') }}" data-mic-volume><span class="lv-pct" x-text="Math.round(micVolume*100)+' %'"></span></label>
                <div class="lv-seg">
                    <button type="button" :class="{ on: micMode==='tout' }" @click="setMicMode('tout')" data-mic-mode="tout">{{ __('Musique et ambiance') }}</button>
                    <button type="button" :class="{ on: micMode==='voix' }" @click="setMicMode('voix')" data-mic-mode="voix">{{ __('Voix seule') }}</button>
                </div>
                <p class="text-xs opacity-70" x-text="micMode==='voix' ? trad('Les bruits autour sont réduits : une musique jouée à côté s\'entendra mal.') : trad('Tout s\'entend, y compris la musique d\'un autre appareil posé à côté.')"></p>
            </div>
            @if($isHost)
            <div class="lv-media" data-mixer-studio>
                <div class="lv-row"><svg class="lv-i lv-i-sm"><use href="#i-music"/></svg><span class="flex-1">{{ __('Son du studio') }}</span><button type="button" class="lv-chip" @click="panel='studio'">{{ __('Choisir un fichier') }}</button></div>
                <div class="lv-meter" data-meter-studio><i :style="'width:'+Math.round(levels.studio*100)+'%'"></i></div>
                <label class="lv-vol" x-show="studio.audio" x-cloak><svg class="lv-i lv-i-sm"><use href="#i-music"/></svg><input type="range" min="0" max="1" step="0.05" :value="studio.audio?.volume" @input="media.set('audio','volume',$event.target.value)" aria-label="{{ __('Volume du son') }}"><span class="lv-pct" x-text="Math.round((studio.audio?.volume ?? 1)*100)+' %'"></span></label>
                <label class="lv-vol" x-show="studio.visual?.kind==='video' && studio.visual?.sound" x-cloak><svg class="lv-i lv-i-sm"><use href="#i-image"/></svg><input type="range" min="0" max="1" step="0.05" :value="studio.visual?.volume" @input="media.set('visual','volume',$event.target.value)" aria-label="{{ __('Volume de la vidéo') }}"><span class="lv-pct" x-text="Math.round((studio.visual?.volume ?? 1)*100)+' %'"></span></label>
                <label class="lv-toggle"><input type="checkbox" :checked="monitorOn" @change="setMonitor($event.target.checked)" data-monitor> {{ __('L\'écouter aussi dans mon haut-parleur') }}</label>
                <label class="lv-toggle"><input type="checkbox" :checked="voiceOver" @change="setVoiceOver($event.target.checked)" data-mixer-voice-over> {{ __('Parler par-dessus le son (garder mon micro)') }}</label>
            </div>
            @endif
        </div>
    </div>

    @if($isHost)
    {{-- Studio : photo ou vidéo en arrière-plan, son ou vidéo diffusés dans le live --}}
    <div class="lv-sheet" x-show="panel==='studio'" x-cloak data-no-tap data-no-swipe @click.stop data-studio-sheet>
        <div class="lv-sheet-head"><b>{{ __('Studio') }}</b><small class="opacity-70">{{ __('Vos fichiers restent sur votre téléphone.') }}</small></div>
        <div class="p-3 space-y-3">
            <div class="lv-studio-pick">
                <button type="button" class="btn btn-ghost" x-show="camPipeline" @click="pickMedia('fondFile')" data-studio-fond><svg class="lv-i"><use href="#i-image"/></svg> {{ __('Arrière-plan (photo ou vidéo)') }}</button>
                <button type="button" class="btn btn-ghost" @click="pickMedia('sonFile')" data-studio-son><svg class="lv-i"><use href="#i-music"/></svg> {{ __('Jouer un son ou une vidéo') }}</button>
            </div>
            <input type="file" x-ref="fondFile" class="hidden" accept="image/*,video/*" @change="chooseMedia($event,'fond')" data-studio-fond-input>
            <input type="file" x-ref="sonFile" class="hidden" accept="audio/*,video/*" @change="chooseMedia($event,'studio')" data-studio-son-input>
            <p class="text-xs opacity-70" x-show="camPipeline">{{ __('Arrière-plan : on voit seulement, sans son, même caméra coupée. « Jouer » : tout le monde voit et entend, vous aussi.') }}</p>

            <div class="lv-media" x-show="studio.visual" x-cloak data-studio-visual>
                <div class="lv-row"><svg class="lv-i lv-i-sm"><use href="#i-image"/></svg><span class="flex-1 truncate" x-text="studio.visual?.name"></span><button type="button" class="btn btn-ghost btn-sm" @click="removeMedia('visual')" data-studio-remove-visual>{{ __('Retirer') }}</button></div>
                <div class="lv-seg" x-show="camPipeline">
                    <button type="button" :class="{ on: studio.visual?.mode==='derriere' }" @click="setBackdropMode('derriere')" data-mode="derriere">{{ __('Derrière moi') }}</button>
                    <button type="button" :class="{ on: studio.visual?.mode==='petit' }" @click="setBackdropMode('petit')" data-mode="petit">{{ __('Moi en petit') }}</button>
                    <button type="button" :class="{ on: studio.visual?.mode==='plein' }" @click="setBackdropMode('plein')" data-mode="plein">{{ __('Image seule') }}</button>
                </div>
                <div class="lv-media-ctl" x-show="studio.visual?.kind==='video'">
                    <button type="button" class="lv-chip" @click="media.toggle('visual')"><svg class="lv-i lv-i-sm"><use :href="studio.visual?.playing ? '#i-pause' : '#i-play'"/></svg> <span x-text="studio.visual?.playing ? trad('Pause') : trad('Lecture')"></span></button>
                    <button type="button" class="lv-chip" @click="media.restart('visual')"><svg class="lv-i lv-i-sm"><use href="#i-rewind"/></svg> {{ __('Début') }}</button>
                    <button type="button" class="lv-chip" :class="{ on: studio.visual?.loop }" @click="media.set('visual','loop',!studio.visual?.loop)" :aria-pressed="!!studio.visual?.loop" data-loop-visual><svg class="lv-i lv-i-sm"><use href="#i-repeat"/></svg> {{ __('En boucle') }}</button>
                    <button type="button" class="lv-chip" x-show="studio.visual?.from==='studio'" :class="{ on: studio.visual?.sound }" @click="media.set('visual','sound',!studio.visual?.sound)" :aria-pressed="!!studio.visual?.sound" data-sound-visual><svg class="lv-i lv-i-sm"><use :href="studio.visual?.sound ? '#i-volume' : '#i-volume-x'"/></svg> <span x-text="studio.visual?.sound ? trad('Son activé') : trad('Son coupé')"></span></button>
                </div>
                <label class="lv-vol" x-show="studio.visual?.kind==='video' && studio.visual?.sound"><svg class="lv-i lv-i-sm"><use href="#i-volume"/></svg><input type="range" min="0" max="1" step="0.05" :value="studio.visual?.volume" @input="media.set('visual','volume',$event.target.value)" aria-label="{{ __('Volume de la vidéo') }}"></label>
            </div>

            <div class="lv-media" x-show="studio.audio" x-cloak data-studio-audio>
                <div class="lv-row"><svg class="lv-i lv-i-sm"><use href="#i-music"/></svg><span class="flex-1 truncate" x-text="studio.audio?.name"></span><button type="button" class="btn btn-ghost btn-sm" @click="removeMedia('audio')" data-studio-remove-audio>{{ __('Retirer') }}</button></div>
                <div class="lv-media-ctl">
                    <button type="button" class="lv-chip" @click="media.toggle('audio')" data-play-audio><svg class="lv-i lv-i-sm"><use :href="studio.audio?.playing ? '#i-pause' : '#i-play'"/></svg> <span x-text="studio.audio?.playing ? trad('Pause') : trad('Lecture')"></span></button>
                    <button type="button" class="lv-chip" @click="media.restart('audio')"><svg class="lv-i lv-i-sm"><use href="#i-rewind"/></svg> {{ __('Début') }}</button>
                    <button type="button" class="lv-chip" :class="{ on: studio.audio?.loop }" @click="media.set('audio','loop',!studio.audio?.loop)" :aria-pressed="!!studio.audio?.loop" data-loop-audio><svg class="lv-i lv-i-sm"><use href="#i-repeat"/></svg> {{ __('En boucle') }}</button>
                </div>
                <label class="lv-vol"><svg class="lv-i lv-i-sm"><use href="#i-volume"/></svg><input type="range" min="0" max="1" step="0.05" :value="studio.audio?.volume" @input="media.set('audio','volume',$event.target.value)" aria-label="{{ __('Volume du son') }}"></label>
            </div>

            <label class="lv-toggle" x-show="studio.audio || (studio.visual?.kind==='video' && studio.visual?.from==='studio')" x-cloak><input type="checkbox" :checked="voiceOver" @change="setVoiceOver($event.target.checked)" data-voice-over> {{ __('Parler par-dessus le son (garder mon micro)') }}</label>
            <p class="text-xs opacity-70">{{ __('Quand le son est diffusé, tout le monde l\'entend et votre micro se coupe. Touchez « Micro » pour reprendre la parole.') }}</p>
        </div>
    </div>

    {{-- Filtres --}}
    <div class="lv-sheet" x-show="panel==='filters'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>{{ __('Filtres') }}</b><small class="opacity-70" x-show="!filtersOk">{{ __('Non pris en charge par ce navigateur') }}</small></div>
        <div class="lv-filters"><template x-for="(f,k) in filters" :key="k"><button :class="{ on: filterKey===k }" @click="setFilter(k)"><i class="lv-fswatch" :style="'filter:'+(f.css||'none')"></i><small x-text="f.label"></small></button></template></div>
    </div>

    @endif

    {{-- Invités (hôte et modérateurs) --}}
    <div class="lv-sheet" x-show="panel==='guests'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>{{ __('Monter sur scène') }}</b><small class="opacity-70" x-show="invPicked.length" x-text="invPicked.length + ' coché(s)'"></small></div>
        <div class="p-3 space-y-3 lv-scroll">
            <div x-show="requests.length" x-cloak>
                <p class="lv-sub">{{ __('Demandes') }}</p>
                <template x-for="g in requests" :key="g.id"><div class="lv-row"><span class="flex-1" x-text="g.name"></span><button class="btn btn-primary btn-sm" @click="answerRequest(g.id,'accept')">{{ __('Accepter') }}</button><button class="btn btn-ghost btn-sm" @click="answerRequest(g.id,'decline')">{{ __('Refuser') }}</button></div></template>
            </div>
            <div x-show="guests.some(g=>g.status!=='requested')" x-cloak>
                <p class="lv-sub">{{ __('À l\'écran et invités') }}</p>
                <template x-for="g in guests.filter(g=>g.status!=='requested')" :key="g.id"><div class="lv-row"><span class="flex-1" x-text="g.name"></span><small class="opacity-70" x-text="g.status==='joined'?'sur scène':'invité'"></small>
                    <button class="btn btn-ghost btn-sm" x-show="isHost && g.status==='joined'" @click="setFocus(layoutFocus===g.id ? null : g.id)" x-text="layoutFocus===g.id ? 'Vedette ✓' : 'Vedette'"></button>
                    <template x-if="g.status==='joined' && g.id !== hostId && (isHost || !modIds.includes(g.id))"><span class="inline-flex gap-1">
                        <button class="btn btn-ghost btn-sm" @click="quickMute(g.id,'mic')" :aria-label="lockOf(g.id,'mic') ? 'Autoriser son micro' : 'Couper son micro'" data-quick-mic><svg class="lv-i"><use :href="lockOf(g.id,'mic') ? '#i-mic-off' : '#i-mic'"/></svg></button>
                        <button class="btn btn-ghost btn-sm" @click="quickMute(g.id,'cam')" :aria-label="lockOf(g.id,'cam') ? 'Autoriser sa caméra' : 'Couper sa caméra'" data-quick-cam><svg class="lv-i"><use :href="lockOf(g.id,'cam') ? '#i-video-off' : '#i-video'"/></svg></button></span></template>
                    <button class="btn btn-ghost btn-sm" x-show="isHost || !modIds.includes(g.id)" @click="removeGuest(g.id)">{{ __('Retirer') }}</button></div></template>
            </div>
            <div data-invite-list>
                <p class="lv-sub">{{ __('Inviter sur scène') }}</p>
                <input type="search" class="input w-full" placeholder="{{ __('Chercher un ami ou n\'importe quel membre…') }}" x-model="invQuery" @input="searchInvitables()" data-invite-search>
                <p class="text-sm opacity-70 mt-2" x-show="invLoading">{{ __('Chargement…') }}</p>
                <div class="mt-2" x-show="friendsList.length" x-cloak>
                    <div class="flex items-center justify-between mb-1"><p class="lv-sub !mb-0">{{ __('Mes amis') }}</p><button type="button" class="text-xs font-bold" style="color:#ff6b8b" @click="pickAll(friendsList)" data-pick-friends>{{ __('Tout cocher') }}</button></div>
                    <template x-for="u in friendsList" :key="u.id"><label class="lv-row lv-pick" :class="{ picked: isPicked(u) }"><input type="checkbox" :checked="isPicked(u)" :disabled="!!u.state" @change="togglePick(u)" data-pick><img :src="u.avatar" class="lv-row-avatar" alt=""><span class="flex-1" x-text="u.name"></span><small class="opacity-70" x-show="u.state" x-text="u.state==='joined' ? 'sur scène' : (u.state==='invited' ? 'invité' : 'demande')"></small></label></template>
                </div>
                <div class="mt-3" x-show="othersList.length" x-cloak>
                    <div class="flex items-center justify-between mb-1"><p class="lv-sub !mb-0">{{ __('Autres personnes') }}</p><button type="button" class="text-xs font-bold" style="color:#ff6b8b" @click="pickAll(othersList)">{{ __('Tout cocher') }}</button></div>
                    <template x-for="u in othersList" :key="u.id"><label class="lv-row lv-pick" :class="{ picked: isPicked(u) }"><input type="checkbox" :checked="isPicked(u)" :disabled="!!u.state" @change="togglePick(u)" data-pick><img :src="u.avatar" class="lv-row-avatar" alt=""><span class="flex-1" x-text="u.name"></span><small class="opacity-70" x-text="u.state ? (u.state==='joined' ? 'sur scène' : (u.state==='invited' ? 'invité' : 'demande')) : (u.why==='viewer' ? 'regarde' : '')"></small></label></template>
                </div>
                <p class="text-sm opacity-70 mt-2" x-show="!invitables.length && !invLoading">{{ __('Aucun résultat. Tapez un nom pour chercher n\'importe quel membre.') }}</p>
            </div>
            <div x-show="isHost || canModerate" x-cloak>
                <p class="lv-sub">{{ __('Calme sur scène') }} <small class="opacity-70">{{ __('(hôte et modérateurs)') }}</small></p>
                <div class="grid grid-cols-2 gap-2 mb-2" data-mute-all>
                    <button type="button" class="btn btn-ghost btn-sm" @click="muteAll('mic')" data-mute-all-mic>{{ __('Couper les micros') }}</button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="muteAll('cam')" data-mute-all-cam>{{ __('Couper les caméras') }}</button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="muteAll('mic', true)">{{ __('Autoriser les micros') }}</button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="muteAll('cam', true)">{{ __('Autoriser les caméras') }}</button>
                </div>
            </div>
            <div x-show="isHost" x-cloak>
                <button type="button" class="btn btn-ghost w-full" @click="panel='layouts'" data-open-layouts><svg class="lv-i"><use href="#i-layout"/></svg> {{ __('Choisir l\'affichage et les places') }}</button>
                <label class="lv-toggle"><input type="checkbox" :checked="allowJoinRequests" @change="toggleRequests()"> {{ __('Autoriser les spectateurs à demander à rejoindre') }}</label>
            </div>
        </div>
        <div class="lv-pick-bar" x-show="invPicked.length" x-cloak>
            <button type="button" class="btn btn-primary w-full" @click="inviteSelected()" :disabled="invSending" data-invite-send><span x-text="invSending ? trad('Envoi…') : 'Inviter ' + invPicked.length + (invPicked.length > 1 ? ' personnes' : ' personne')"></span></button>
        </div>
    </div>

    @if($isHost)
    {{-- Affichage du live : type d'affichage + place de chacun (vedette, modérateurs, invités) --}}
    <div class="lv-sheet" x-show="panel==='layouts'" x-cloak data-no-tap @click.stop data-layouts-sheet>
        <div class="lv-sheet-head"><b>{{ __('Affichage du live') }}</b></div>
        <div class="p-4 space-y-3">
            <div class="lv-layouts" data-layouts>
                <template x-for="[k,l] in [['auto',trad('Animateur en haut')],['solo',trad('Moi seul')],['grid',trad('Grille')],['spotlight','Vedette'],['strip',trad('Vedette + bande')],['side','Sur le côté'],['split','Côte à côte'],['stack',trad('Haut et bas')],['float','Incrustation']]" :key="k"><button :class="{ on: layout===k }" @click="setLayout(k)"><i :class="'lv-lay lv-lay-'+k"></i><small x-text="l"></small></button></template>
            </div>
            <p class="text-xs opacity-70">{{ __('Un cadre apparaît seulement quand quelqu\'un monte sur scène. Pendant le live, touchez un cadre pour le mettre en grand (le vôtre aussi).') }}</p>
            <p class="lv-sub !mb-1">{{ __('Places') }} <small class="opacity-70">{{ __('· touchez une place puis une autre pour les échanger') }}</small></p>
            <div class="lv-mini" :data-layout="layout === 'auto' ? 'spotlight' : layout" :data-n="stage.length + 1" data-mini>
                <template x-for="(p,i) in stage" :key="p.id">
                    <button type="button" class="lv-mini-cell" :class="{ sel: pickSlot===i, lead: i===0 }" :style="'--i:'+i" @click="swapSlot(i)" data-slot>
                        <b x-text="i+1"></b>
                        <img :src="p.avatar" alt="">
                        <span x-text="p.name"></span>
                        <small x-text="i===0 ? 'Vedette' : (p.status==='host' ? trad('Hôte') : (p.mod ? 'Modérateur' : (p.status==='invited' ? 'Invité(e)…' : 'Invité')))"></small>
                    </button>
                </template>
                <button type="button" class="lv-mini-cell free" :style="'--i:'+stage.length" @click="openGuests()" data-slot-free><b>+</b><span>{{ __('Inviter') }}</span></button>
            </div>
            <div class="flex gap-2" x-show="pickSlot !== null && pickSlot > 0" x-cloak>
                <button type="button" class="btn btn-primary btn-sm" @click="makeLead(pickSlot)">{{ __('Mettre en vedette') }}</button>
                <button type="button" class="btn btn-ghost btn-sm" @click="pickSlot=null">{{ __('Annuler') }}</button>
            </div>
            <p class="text-xs opacity-70">{{ __('La place de chaque invité reste réservée tant qu\'il est invité, même s\'il n\'est pas encore là. Les modérateurs se placent comme les invités.') }}</p>
        </div>
    </div>
    @endif

    @if($isHost)
    {{-- Réglages --}}
    <div class="lv-sheet" x-show="panel==='settings'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>{{ __('Réglages du live') }}</b></div>
        <div class="p-4 space-y-3">
            <label class="lv-switch"><input type="checkbox" :checked="allowComments" @change="toggleSetting('allow_comments')"> {{ __('Commentaires activés') }}</label>
            <label class="lv-switch"><input type="checkbox" :checked="allowReactions" @change="toggleSetting('allow_reactions')"> {{ __('Cœurs activés') }}</label>
            <label class="block text-sm">{{ __('Mode lent') }}
                <select class="select w-full" x-model="settingsForm.slow"><option value="0">{{ __('Désactivé') }}</option>@foreach(config('live.slow_mode_options') as $s)@if($s>0)<option value="{{ $s }}">{{ __('1 message toutes les') }} {{ $s }} s</option>@endif @endforeach</select></label>
            <label class="block text-sm">{{ __('Objectif de cadeaux (XOF)') }}
                <input class="input w-full" type="number" min="100" step="100" x-model="settingsForm.goal_amount" placeholder="{{ __('Laisser vide pour aucun') }}"></label>
            <label class="block text-sm" x-show="settingsForm.goal_amount">{{ __('Intitulé de l\'objectif') }}
                <input class="input w-full" maxlength="60" x-model="settingsForm.goal_label" placeholder="{{ __('Ex. Nouveau micro') }}"></label>
            <button class="btn btn-primary w-full" @click="saveSettings()">{{ __('Enregistrer') }}</button>
        </div>
    </div>

    {{-- Duel --}}
    <div class="lv-sheet" x-show="panel==='battle'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b><svg class="lv-i lv-i-sm"><use href="#i-swords"/></svg> {{ __('Match de cadeaux') }}</b></div>
        <div class="p-4 space-y-3">
            <template x-if="battle && battle.status==='active'"><div><p class="text-sm mb-2"><b x-text="battleHeadline()"></b></p><p class="text-sm mb-3 opacity-80" x-show="battle.auto_repeat">{{ __('Une nouvelle manche démarre toute seule après chaque fin, jusqu\'à ce que vous arrêtiez.') }}</p><button class="btn btn-danger w-full" @click="endBattle()" data-battle-stop>{{ __('Arrêter le match') }}</button></div></template>
            <template x-if="!battle || battle.status!=='active'">
                <div class="space-y-3">
                    <p class="text-sm">{{ __('Cochez 1 personne pour un match à deux, ou jusqu\'à 3 pour un match à quatre.') }}</p>
                    <div class="lv-battle-pick" data-battle-pick>
                        <template x-for="g in guests.filter(g=>g.status==='joined')" :key="g.id">
                            <button type="button" class="lv-row lv-pick" :class="{ picked: battleForm.opponents.includes(g.id) }" @click="battlePick(g.id)">
                                <span class="flex-1" x-text="g.name"></span>
                                <span x-show="battleForm.opponents.includes(g.id)">✓</span>
                            </button>
                        </template>
                        <p class="text-xs opacity-70" x-show="!guests.some(g=>g.status==='joined')">{{ __('Personne n\'est encore monté sur scène.') }}</p>
                    </div>
                    <label class="block text-sm">{{ __('Durée') }}
                        <select class="select w-full" x-model="battleForm.duration"><option value="60">{{ __('1 minute') }}</option><option value="120">{{ __('2 minutes') }}</option><option value="180">{{ __('3 minutes') }}</option><option value="300">{{ __('5 minutes') }}</option><option value="600">{{ __('10 minutes') }}</option></select></label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="battleForm.repeat" data-battle-repeat> {{ __('Relancer automatiquement après chaque manche, sans limite') }}</label>
                    <button class="btn btn-primary w-full" @click="startBattle()" data-battle-start><span x-text="trad('Lancer le match à ')+(battleForm.opponents.length+1)"></span></button>
                </div>
            </template>
        </div>
    </div>

    {{-- Bilan --}}
    <div class="lv-sheet lv-sheet-center" x-show="panel==='summary'" x-cloak data-no-tap @click.stop>
        <div class="lv-sheet-head"><b>{{ __('Live terminé — bravo !') }}</b></div>
        <div class="lv-summary" x-show="summary">
            <div><b x-text="fmtDuration(summary?.duration_seconds)"></b><small>{{ __('Durée') }}</small></div>
            <div><b x-text="fmt(summary?.total_viewers)"></b><small>{{ __('Spectateurs') }}</small></div>
            <div><b x-text="fmt(summary?.peak_viewers)"></b><small>{{ __('Pic d\'audience') }}</small></div>
            <div><b x-text="fmt(summary?.likes)"></b><small>{{ __('J\'aime') }}</small></div>
            <div><b x-text="fmt(summary?.comments)"></b><small>{{ __('Commentaires') }}</small></div>
            <div><b x-text="fmt(summary?.favorites)"></b><small>{{ __('Favoris') }}</small></div>
            <div><b x-text="fmt(summary?.gifts_total)+' XOF'"></b><small>{{ __('Cadeaux reçus') }}</small></div>
        </div>
        <div class="p-3" x-show="summary && summary.gifts_total > 0">
            <div class="rounded-xl p-3" style="background:rgba(34,197,94,.12)">
                <p class="text-sm">{{ __('Votre gain net :') }} <b x-text="fmt(summary?.earned)+' XOF'"></b></p>
                <p class="text-xs opacity-80 mt-1">{{ __('Déjà crédité dans votre portefeuille, après la commission d\'Attasa (') }}<span x-text="summary?.commission_percent"></span> {{ __('%). Vous pouvez le retirer vers votre Mobile Money.') }}</p>
                <a href="/wallet" class="btn btn-ghost btn-sm mt-2">{{ __('Voir mon portefeuille et retirer') }}</a>
            </div>
        </div>
        <div class="p-3" x-show="summary && summary.top_gifters.length"><p class="text-sm font-semibold mb-1"><svg class="lv-i lv-i-sm lv-c-star"><use href="#i-trophy"/></svg> {{ __('Vos plus grands fans') }}</p>
            <template x-for="(g,i) in (summary?.top_gifters||[])" :key="g.id"><div class="lv-row"><span class="lv-rank" x-text="i+1"></span><img :src="g.avatar" class="lv-row-avatar" alt=""><span class="flex-1" x-text="g.name"></span><b x-text="fmt(g.total)+' XOF'"></b></div></template></div>
        {{-- L'enregistrement n'est jamais publié tout seul : c'est à l'hôte de choisir --}}
        <div class="p-3" x-show="summary && summary.replay" data-replay-choice>
            <div class="rounded-xl p-3" style="background:rgba(59,130,246,.14)">
                <p class="text-sm font-semibold">{{ __('Que faire de l\'enregistrement de ce live ?') }}</p>
                <p class="text-xs opacity-80 mt-1">{{ __('Personne d\'autre ne le verra tant que vous n\'aurez pas choisi de le rediffuser.') }}@if((int) config('live.replay.retention_days') > 0) {{ __('Il sera effacé :n jours après le live : téléchargez-le pour le garder.', ['n' => (int) config('live.replay.retention_days')]) }}@endif</p>
                <div class="grid gap-2 mt-3" x-show="replayChoice!=='supprime'">
                    <button type="button" class="btn w-full" :class="replayChoice==='publie' ? 'btn-primary' : 'btn-ghost'" @click="choisirRediffusion('publie')" data-choix="publie">{{ __('Rediffuser') }}</button>
                    <button type="button" class="btn w-full" :class="replayChoice==='prive' ? 'btn-primary' : 'btn-ghost'" @click="choisirRediffusion('prive')" data-choix="prive">{{ __('Garder pour moi seul') }}</button>
                    <button type="button" class="btn btn-ghost w-full" style="color:#f87171" @click="choisirRediffusion('supprime')" data-choix="supprime">{{ __('Supprimer définitivement') }}</button>
                </div>
                <p class="text-xs mt-2 font-semibold" x-show="replayChoice" x-cloak data-replay-chosen
                   x-text="replayChoice==='publie' ? trad('Il sera rediffusé dès qu\'il sera prêt (quelques minutes).') : replayChoice==='prive' ? trad('Gardé pour vous seul. Vous pourrez le rediffuser ou le supprimer plus tard.') : trad('Supprimé définitivement.')"></p>
                <a :href="summary?.replay_url" x-show="replayChoice!=='supprime'" class="btn btn-ghost btn-sm mt-2">{{ __('Voir et enregistrer sur mon téléphone') }}</a>
            </div>
        </div>
        <div class="p-3"><a href="{{ route('lives.index') }}" class="btn btn-primary w-full">{{ __('Terminer') }}</a></div>
    </div>
    @endif
  </div>
</div>
@endsection
