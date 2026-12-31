@extends('layouts.app')
@section('no_back', true)
@section('no_bottom_nav', '1')
{{-- Une conversation ouverte occupe tout l'écran : ni annonces ni invitations par-dessus la saisie (elles restent sur la liste) --}}
@section('plein_ecran', '1')
@section('title','Messages')
@section('content')
@php
    $estGroupe = $conversation->type === 'group';
    $other = $estGroupe ? null : $conversation->participants->firstWhere('id','!=',auth()->id());
    $moi = $conversation->participants->firstWhere('id', auth()->id());
    $lst = $conversation->listing;
    $titre = $other?->full_name ?? $conversation->name;
    $image = $other?->avatar_url ?? $conversation->avatar_url ?? asset($estGroupe ? 'images/default-group.svg' : 'images/default-avatar.svg');
    $reglages = [
        'id' => $conversation->id, 'me' => auth()->id(), 'group' => $estGroupe, 'name' => $titre, 'avatar' => $image,
        'members' => $membres, 'admin' => ($moi?->pivot->role) === 'admin', 'adminsOnly' => (bool) $conversation->admins_only,
        'blocked' => $other ? auth()->user()->hasBlockedUser($other) : false, 'otherId' => $other?->id,
        'unread' => $nonLus, 'jump' => request()->integer('msg') ?: null, 'receipts' => auth()->user()->show_read_receipts !== false,
        'call' => in_array(request('appel'), ['audio', 'video'], true) ? request('appel') : null,
    ];
@endphp
<div class="wa wa-ouverte">
    @include('messages._liste', ['actif' => $conversation->id])

    <section class="wa-discussion" x-data="messenger(@js($reglages))" @keydown.escape.window="echappe()" @dragover.prevent @drop.prevent="deposer($event)">
        {{-- En-tête --}}
        <header class="wa-tete" x-show="!selection.length">
            <a href="{{ route('messages.index') }}" class="wa-bouton md:hidden" title="{{ __('Retour aux messages') }}" aria-label="{{ __('Retour aux messages') }}"><x-icon name="arrow-left" class="w-5 h-5" /></a>
            <button type="button" class="flex items-center gap-3 flex-1 min-w-0 text-left" @click="$dispatch('ouvrir-infos')">
                <img src="{{ $image }}" alt="" class="wa-avatar wa-avatar-petit">
                <span class="min-w-0">
                    <span class="block font-bold truncate">{{ $titre }}</span>
                    <span class="block text-xs truncate" :class="activite ? 'text-primary' : 'text-muted'" x-text="sousTitre()">{{ $other ? ($other->is_online ? __('En ligne') : '') : '' }}</span>
                </span>
            </button>
            <button type="button" class="wa-bouton" title="{{ __('Appel vidéo') }}" aria-label="{{ __('Appel vidéo') }}" @click="$dispatch('start-call',{conversation_id: {{ $conversation->id }}, type:'video'})"><x-icon name="video" class="w-5 h-5" /></button>
            <button type="button" class="wa-bouton" title="{{ __('Appel audio') }}" aria-label="{{ __('Appel audio') }}" @click="$dispatch('start-call',{conversation_id: {{ $conversation->id }}, type:'audio'})"><x-icon name="phone" class="w-5 h-5" /></button>
            <button type="button" class="wa-bouton" title="{{ __('Rechercher dans la discussion') }}" aria-label="{{ __('Rechercher dans la discussion') }}" @click="rechercheOuvrir()"><x-icon name="search" class="w-5 h-5" /></button>
            <button type="button" class="wa-bouton" title="{{ __('Informations et réglages') }}" aria-label="{{ __('Informations') }}" @click="$dispatch('ouvrir-infos')"><x-icon name="info" class="w-5 h-5" /></button>
        </header>
        {{-- Barre de sélection multiple --}}
        <header class="wa-tete" x-show="selection.length" x-cloak>
            <button type="button" class="wa-bouton" @click="selection=[]" aria-label="{{ __('Annuler') }}"><x-icon name="x" class="w-5 h-5" /></button>
            <span class="font-bold flex-1" x-text="selection.length"></span>
            <button type="button" class="wa-bouton" title="{{ __('Marquer important') }}" aria-label="{{ __('Marquer important') }}" @click="selectionImportant()"><x-icon name="star" class="w-5 h-5" /></button>
            <button type="button" class="wa-bouton" title="{{ __('Copier') }}" aria-label="{{ __('Copier') }}" @click="selectionCopier()"><x-icon name="copy" class="w-5 h-5" /></button>
            <button type="button" class="wa-bouton" title="{{ __('Transférer') }}" aria-label="{{ __('Transférer') }}" @click="transfererOuvrir(selectionMessages())"><x-icon name="forward" class="w-5 h-5" /></button>
            <button type="button" class="wa-bouton" title="{{ __('Supprimer') }}" aria-label="{{ __('Supprimer') }}" @click="supprimerDemander(selectionMessages())"><x-icon name="trash" class="w-5 h-5" /></button>
        </header>
        {{-- Recherche dans la discussion --}}
        <div class="wa-barre" x-show="recherche.ouverte" x-cloak>
            <input type="search" x-ref="rechercheChamp" x-model="recherche.q" @input.debounce.300ms="rechercheLancer()" @keydown.enter.prevent="rechercheAller(1)" class="wa-recherche flex-1" placeholder="{{ __('Rechercher dans la discussion') }}" maxlength="100">
            <span class="text-xs text-muted" x-text="recherche.q.length > 1 ? (recherche.resultats.length ? (recherche.rang+1)+'/'+recherche.resultats.length : '0') : ''"></span>
            <button type="button" class="wa-bouton" @click="rechercheAller(1)" aria-label="{{ __('Résultat plus ancien') }}"><x-icon name="chevron-up" class="w-5 h-5" /></button>
            <button type="button" class="wa-bouton" @click="rechercheAller(-1)" aria-label="{{ __('Résultat plus récent') }}"><x-icon name="chevron-down" class="w-5 h-5" /></button>
            <button type="button" class="wa-bouton" @click="recherche.ouverte=false" aria-label="{{ __('Fermer') }}"><x-icon name="x" class="w-5 h-5" /></button>
        </div>
        {{-- Discussion d'une annonce Marketplace : le produit reste sous les yeux --}}
        @if($lst)
        <a href="{{ $lst->trashed() ? '#' : route('marketplace.show', $lst) }}" class="wa-barre">
            @if($lst->first_image_url)<img src="{{ $lst->first_image_url }}" alt="" class="w-11 h-11 rounded-lg object-cover flex-shrink-0">@endif
            <span class="flex-1 min-w-0">
                <span class="block text-sm font-semibold truncate">{{ $lst->title }}</span>
                <span class="block text-xs text-muted">{{ number_format((float) $lst->price, 0, ',', ' ') }} {{ $lst->currency ?: 'XOF' }} · {{ $lst->trashed() ? __('Annonce supprimée') : (\App\Models\MarketplaceListing::STATUSES[$lst->status] ?? $lst->status) }}</span>
            </span>
            <span class="text-xs text-primary flex-shrink-0">{{ __('Voir l\'annonce') }}</span>
        </a>
        @endif
        {{-- Messages épinglés --}}
        <button type="button" class="wa-barre text-left text-xs" x-show="epingles.length" x-cloak @click="epingleSuivante()">
            <x-icon name="pin" class="w-4 h-4 flex-shrink-0 text-primary" />
            <span class="truncate flex-1" x-text="epingles[epingleRang % (epingles.length || 1)]?.text"></span>
            <span x-show="epingles.length>1" class="text-muted" x-text="(epingleRang % (epingles.length || 1) + 1)+'/'+epingles.length"></span>
        </button>

        {{-- Messages --}}
        <div class="relative flex-1 min-h-0">
        <div class="wa-fond" x-ref="chatBody" @scroll.passive="defile()">
            <div class="text-center py-2" x-show="hasMore" x-cloak><button type="button" class="wa-info" @click="loadMore()">{{ __('Messages précédents') }}</button></div>
            <p class="wa-info mx-auto my-4" x-show="!loading && !messages.length" x-cloak>{{ __('Écrivez le premier message.') }}</p>
            <template x-for="(msg, i) in messages" :key="msg.client_key || msg.id">
                <div>
                    <div class="wa-jour" x-show="nouveauJour(i)"><span class="wa-info" x-text="jour(msg.created_at)"></span></div>
                    <div class="wa-jour" x-show="msg.id===premierNonLu"><span class="wa-info wa-non-lus" x-text="nbNonLus === 1 ? trad('1 message non lu') : nbNonLus + ' ' + trad('messages non lus')"></span></div>

                    {{-- Information (groupe, réglages…) --}}
                    <template x-if="msg.type==='system'"><div class="wa-jour" :data-msg="msg.id"><span class="wa-info" x-text="msg.content"></span></div></template>

                    <template x-if="msg.type!=='system'">
                    <div class="wa-rang" :class="{ 'est-mien': mien(msg), 'est-suite': suite(i), 'est-choisi': selection.includes(msg.id), 'est-vise': vise===msg.id, 'a-reactions': reactions(msg).length }"
                         :data-msg="msg.id" @click="rangClic(msg, $event)" @contextmenu.prevent="menuOuvrir(msg)"
                         @touchstart.passive="toucheDebut(msg, $event)" @touchmove.passive="toucheBouge(msg, $event)" @touchend="toucheFin(msg, $event)" @touchcancel="toucheAnnule($event)">
                        <span class="wa-reponse-repere" aria-hidden="true"><x-icon name="reply" class="w-4 h-4" /></span>
                        <div class="wa-bulle" :class="{ 'wa-seul-emoji': seulEmoji(msg), 'wa-autocollant': msg.type==='sticker' && !msg.is_deleted_for_all, 'wa-media': ['image','video','gif'].includes(msg.type) && !msg.is_deleted_for_all && msg.meta?.kind!=='unique' }">
                            <button type="button" class="wa-chevron" @click.stop="menuOuvrir(msg)" aria-label="{{ __('Options du message') }}"><x-icon name="chevron-down" class="w-4 h-4" /></button>
                            <div class="wa-auteur" x-show="cfg.group && !mien(msg) && !suite(i)" :style="{ color: couleur(msg.sender_id) }" x-text="nomDe(msg.sender_id, msg.sender)"></div>

                            <template x-if="msg.is_deleted_for_all">
                                <p class="italic text-muted"><x-icon name="ban" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <span x-text="mien(msg) ? trad('Vous avez supprimé ce message') : trad('Ce message a été supprimé')"></span></p>
                            </template>

                            <template x-if="!msg.is_deleted_for_all">
                            <div>
                                <div class="wa-transfere" x-show="msg.forwarded_from_id"><x-icon name="forward" class="w-3 h-3" /> {{ __('Transféré') }}</div>
                                <button type="button" class="wa-citation" x-show="msg.reply_to" @click.stop="allerA(msg.reply_to_id)">
                                    <strong x-text="msg.reply_to ? (msg.reply_to.sender_id===cfg.me ? trad('Vous') : nomDe(msg.reply_to.sender_id, msg.reply_to.sender)) : ''"></strong>
                                    <span x-text="msg.reply_to ? apercu(msg.reply_to) : ''"></span>
                                </button>

                                {{-- Photo, vidéo, GIF --}}
                                <template x-if="msg.type==='image' && !msg.meta?.kind"><img :src="msg.attachment_url" alt="" class="wa-image" loading="lazy" @click.stop="voir(msg)"></template>
                                <template x-if="msg.type==='video' && !msg.meta?.kind"><video :src="msg.attachment_url" class="wa-image" controls playsinline preload="metadata" @click.stop></video></template>
                                <template x-if="msg.type==='gif'"><img :src="msg.gif_url" alt="GIF" class="wa-image" loading="lazy"></template>
                                <template x-if="msg.type==='sticker'"><img :src="msg.sticker_url" alt="Sticker" class="wa-sticker" loading="lazy" draggable="false"></template>

                                {{-- Vue unique --}}
                                <template x-if="msg.meta?.kind==='unique'">
                                    <button type="button" class="wa-carte" @click.stop="ouvrirUnique(msg)">
                                        <x-icon name="eye" class="w-5 h-5" />
                                        <span class="text-left"><strong class="block" x-text="msg.meta.media==='video' ? trad('Vidéo à vue unique') : trad('Photo à vue unique')"></strong>
                                        <span class="text-xs text-muted" x-text="etatUnique(msg)"></span></span>
                                    </button>
                                </template>

                                {{-- Message vocal ou son --}}
                                <template x-if="msg.type==='audio'">
                                    <div class="wa-vocal" @click.stop>
                                        <button type="button" class="wa-lecture" @click="jouer(msg)" :aria-label="lecture.id===msg.id && !lecture.pause ? trad('Pause') : trad('Écouter')">
                                            <svg viewBox="0 0 24 24" class="w-5 h-5" fill="currentColor"><path x-show="!(lecture.id===msg.id && !lecture.pause)" d="M8 5v14l11-7z"/><path x-show="lecture.id===msg.id && !lecture.pause" d="M6 5h4v14H6zM14 5h4v14h-4z"/></svg>
                                        </button>
                                        <span class="flex-1 min-w-0">
                                            <span class="wa-onde" @click="avancer(msg, $event)">
                                                <template x-for="(h,n) in onde(msg.id)" :key="n"><i :style="'height:'+h+'%'" :class="lecture.id===msg.id && n/32 <= lecture.part && 'est-joue'"></i></template>
                                            </span>
                                            <span class="flex items-center gap-2 text-[11px] text-muted">
                                                <span x-text="duree(lecture.id===msg.id && lecture.temps ? lecture.temps : msg.duration)"></span>
                                                <span :class="ecoute(msg) ? 'wa-ecoute' : ''"><x-icon name="mic" class="w-3 h-3" /></span>
                                            </span>
                                        </span>
                                        <button type="button" class="wa-vitesse" x-show="lecture.id===msg.id" @click="changerVitesse()" x-text="lecture.vitesse+'×'"></button>
                                    </div>
                                </template>

                                {{-- Document --}}
                                <template x-if="msg.type==='file'">
                                    <a :href="msg.attachment_url" target="_blank" rel="noopener" class="wa-carte" @click.stop :download="msg.attachment_name">
                                        <x-icon name="file" class="w-6 h-6 flex-shrink-0" />
                                        <span class="min-w-0"><strong class="block truncate" x-text="msg.attachment_name || trad('Fichier')"></strong><span class="text-xs text-muted" x-text="poids(msg.attachment_size)"></span></span>
                                        <x-icon name="download" class="w-5 h-5 flex-shrink-0" />
                                    </a>
                                </template>

                                {{-- Sondage --}}
                                <template x-if="msg.meta?.kind==='poll'">
                                    <div class="wa-sondage" @click.stop>
                                        <p class="font-semibold" x-text="msg.meta.question"></p>
                                        <p class="text-xs text-muted mb-1" x-text="msg.meta.multiple ? trad('Plusieurs réponses possibles') : trad('Une seule réponse')"></p>
                                        <template x-for="(o,n) in msg.meta.options" :key="n">
                                            <button type="button" class="wa-choix" @click="voter(msg,n)">
                                                <span class="flex items-center gap-2"><span class="wa-rond" :class="aVote(msg,n) && 'est-coche'"></span><span class="flex-1 text-left" x-text="o"></span><span class="text-xs" x-text="votants(msg,n).length"></span></span>
                                                <span class="wa-jauge"><i :style="'width:'+part(msg,n)+'%'"></i></span>
                                                <span class="block text-left text-[11px] text-muted" x-show="votants(msg,n).length" x-text="votants(msg,n).map(u=>nomDe(u)).join(', ')"></span>
                                            </button>
                                        </template>
                                    </div>
                                </template>

                                {{-- Position --}}
                                <template x-if="msg.meta?.kind==='location'">
                                    <a class="wa-carte" target="_blank" rel="noopener" :href="'https://www.openstreetmap.org/?mlat='+msg.meta.lat+'&mlon='+msg.meta.lng+'#map=17/'+msg.meta.lat+'/'+msg.meta.lng" @click.stop>
                                        <x-icon name="map-pin" class="w-8 h-8 text-primary flex-shrink-0" />
                                        <span><strong class="block">{{ __('Position partagée') }}</strong><span class="text-xs text-muted">{{ __('Ouvrir la carte') }}</span></span>
                                    </a>
                                </template>

                                {{-- Contact --}}
                                <template x-if="msg.meta?.kind==='contact'">
                                    <div class="wa-contact" @click.stop>
                                        <span class="flex items-center gap-3"><img :src="msg.meta.avatar || '/images/default-avatar.svg'" alt="" class="avatar avatar-md"><strong x-text="msg.meta.name"></strong></span>
                                        <span class="wa-contact-actions">
                                            <button type="button" x-show="msg.meta.user_id!==cfg.me" @click="ecrireA(msg.meta.user_id)">{{ __('Écrire') }}</button>
                                            <a :href="'/'+msg.meta.username">{{ __('Voir le profil') }}</a>
                                        </span>
                                    </div>
                                </template>

                                {{-- Appel --}}
                                <template x-if="msg.type==='call_log'">
                                    <button type="button" class="wa-carte" @click.stop="appeler(msg.meta?.call_type || 'audio')">
                                        <span class="wa-appel" :class="!mien(msg) && msg.meta?.status!=='ended' && 'est-manque'"><x-icon name="phone" class="w-5 h-5" x-show="msg.meta?.call_type!=='video'" /><x-icon name="video" class="w-5 h-5" x-show="msg.meta?.call_type==='video'" /></span>
                                        <span class="text-left"><strong class="block" x-text="titreAppel(msg)"></strong><span class="text-xs text-muted" x-text="msg.meta?.duration ? duree(msg.meta.duration) : trad('Toucher pour rappeler')"></span></span>
                                    </button>
                                </template>

                                {{-- Aperçu de lien --}}
                                <template x-if="msg.meta?.preview">
                                    <a class="wa-lien" :href="msg.meta.preview.url" target="_blank" rel="noopener nofollow" @click.stop>
                                        <strong x-text="msg.meta.preview.title"></strong>
                                        <span x-text="msg.meta.preview.description"></span>
                                        <em x-text="msg.meta.preview.domain"></em>
                                    </a>
                                </template>

                                <span class="wa-texte" x-show="msg.content && !msg.meta?.kind && msg.type!=='call_log'" x-html="mise(msg)"></span>
                            </div>
                            </template>

                            <span class="wa-meta">
                                <x-icon name="clock" class="w-3 h-3" x-show="msg.is_ephemeral" />
                                <x-icon name="star-fill" class="w-3 h-3" x-show="msg.starred" />
                                <span x-show="msg.edited_at && !msg.is_deleted_for_all">{{ __('modifié') }}</span>
                                <span x-text="heure(msg.created_at)"></span>
                                <template x-if="mien(msg) && !msg.is_deleted_for_all && msg.type!=='call_log'">
                                    <span class="inline-flex" :title="libelleStatut(msg)">
                                        <x-icon name="clock" class="w-3 h-3" x-show="statut(msg)==='attente'" />
                                        <button type="button" class="wa-echec" x-show="statut(msg)==='echec'" @click.stop="reessayer(msg)" aria-label="{{ __('Non envoyé : toucher pour réessayer') }}">!</button>
                                        <svg class="wa-coches" :class="statut(msg)==='read' && 'est-lu'" viewBox="0 0 12 12" x-show="statut(msg)==='sent'" role="img" aria-label="{{ __('Envoyé') }}"><path d="M1 6.5 4.2 9.7 11 2.5"/></svg>
                                        <svg class="wa-coches" :class="statut(msg)==='read' && 'est-lu'" viewBox="0 0 18 12" x-show="statut(msg)==='delivered' || statut(msg)==='read'" role="img" :aria-label="libelleStatut(msg)"><path d="M1 6.5 4.2 9.7 11 2.5"/><path d="M8.6 9.7 17 2.5M7 8.2l1.6 1.5"/></svg>
                                    </span>
                                </template>
                            </span>

                            <button type="button" class="wa-reactions" x-show="reactions(msg).length" @click.stop="reactionsVoir=msg">
                                <template x-for="r in reactions(msg)" :key="r.emoji"><span x-text="r.emoji"></span></template>
                                <b x-show="(msg.reactions||[]).length>1" x-text="(msg.reactions||[]).length"></b>
                            </button>
                        </div>
                    </div>
                    </template>
                </div>
            </template>
            <div class="wa-rang" x-show="activite" x-cloak><div class="wa-bulle wa-points"><i></i><i></i><i></i></div></div>
        </div>
        <button type="button" class="wa-bas" x-show="!enBas" x-cloak @click="toutEnBas()" aria-label="{{ __('Aller au dernier message') }}">
            <span class="wa-pastille" x-show="nouveaux" x-text="nouveaux"></span><x-icon name="chevron-down" class="w-5 h-5" />
        </button>
        </div>

        {{-- Saisie --}}
        <footer class="wa-pied">
            <p class="wa-info mx-auto" x-show="cfg.blocked" x-cloak>{{ __('Vous avez bloqué ce contact.') }} <button type="button" class="text-primary underline" @click="debloquer()">{{ __('Débloquer') }}</button></p>
            <p class="wa-info mx-auto" x-show="!cfg.blocked && cfg.group && cfg.adminsOnly && !cfg.admin" x-cloak>{{ __('Seuls les administrateurs peuvent envoyer des messages.') }}</p>
            <div x-show="!cfg.blocked && !(cfg.group && cfg.adminsOnly && !cfg.admin)">
                <div x-show="reponse || modification" x-cloak class="wa-repondre">
                    <span class="flex-1 min-w-0">
                        <strong x-text="modification ? trad('Modifier le message') : (reponse?.sender_id===cfg.me ? trad('Vous') : nomDe(reponse?.sender_id, reponse?.sender))"></strong>
                        <span class="block truncate text-muted" x-text="apercu(modification || reponse || {})"></span>
                    </span>
                    <button type="button" class="wa-bouton" @click="annulerContexte()" aria-label="{{ __('Annuler') }}"><x-icon name="x" class="w-4 h-4" /></button>
                </div>
                @if($lst && ! $lst->trashed() && $lst->user_id !== auth()->id())
                {{-- Même logique que sur l'annonce : l'acheteur touche une question au lieu de la taper --}}
                <div class="flex gap-2 overflow-x-auto hide-scroll pb-2">
                    @foreach($lst->questionsRapides() as $question)
                    <button type="button" class="quick-ask flex-shrink-0" @click="envoyerTexte(@js($question))">{{ $question }}</button>
                    @endforeach
                </div>
                @endif
                {{-- Mentions dans un groupe --}}
                <div class="wa-mentions" x-show="mentionsProposees.length" x-cloak>
                    <template x-for="u in mentionsProposees" :key="u.id">
                        <button type="button" @click="mentionner(u)"><img :src="u.avatar_url" alt="" class="avatar avatar-sm"> <span x-text="u.name"></span></button>
                    </template>
                </div>
                <div class="flex items-end gap-1" x-show="!voc.on">
                    <div class="wa-saisie">
                        <button type="button" class="wa-bouton" @click="emojisOuverts=!emojisOuverts; joindreOuvert=false" aria-label="{{ __('Emojis, stickers et GIF') }}" :aria-expanded="emojisOuverts"><x-icon name="smile" class="w-5 h-5" /></button>
                        <textarea x-ref="input" x-model="newMessage" @focus="emojisOuverts=false" @input="saisie()" @keydown="touche($event)" @paste="coller($event)" placeholder="{{ __('Message') }}" rows="1" maxlength="20000"></textarea>
                        <button type="button" class="wa-bouton" @click="joindreOuvert=!joindreOuvert; emojisOuverts=false" aria-label="{{ __('Joindre') }}"><x-icon name="paperclip" class="w-5 h-5" /></button>
                        <label class="wa-bouton cursor-pointer" x-show="!newMessage.trim()" title="{{ __('Appareil photo') }}">
                            <input type="file" accept="image/*,video/*" capture="environment" class="hidden" @change="choisirFichiers($event)"><x-icon name="camera" class="w-5 h-5" />
                        </label>
                    </div>
                    {{-- Message vocal : maintenir pour parler (glisser à gauche : annuler, vers le haut : verrouiller), ou toucher une fois. --}}
                    <button type="button" class="wa-envoyer" x-show="!newMessage.trim() && !modification" @click="vocDemarrer()" @pointerdown="vocAppui($event)" title="{{ __('Enregistrer un message vocal') }}" aria-label="{{ __('Enregistrer un message vocal') }}"><x-icon name="mic" class="w-5 h-5" /></button>
                    <button type="button" class="wa-envoyer" x-show="newMessage.trim() || modification" x-cloak @click="send()" aria-label="{{ __('Envoyer') }}"><x-icon name="send" class="w-5 h-5" /></button>
                </div>
                <div class="expr-place" x-ref="expressions" @expr-emoji="inserer($event.detail)" @expr-sticker="envoyerSticker($event.detail)"></div>
                <div class="wa-enregistre" x-show="voc.on" x-cloak>
                    <button type="button" class="wa-bouton text-red-500" @click="vocAnnuler()" aria-label="{{ __('Annuler') }}"><x-icon name="trash" class="w-5 h-5" /></button>
                    <span class="wa-voyant" :class="voc.pause && 'est-en-pause'"></span>
                    <span class="font-semibold text-sm" x-text="duree(voc.secondes) || '0:00'"></span>
                    <span class="flex-1 text-xs text-muted truncate" x-text="voc.verrou ? trad('Enregistrement…') : trad('◀ Glisser pour annuler · ▲ verrouiller')"></span>
                    <button type="button" class="wa-bouton" x-show="voc.verrou" @click="vocPause()" :aria-label="voc.pause ? trad('Reprendre') : trad('Pause')"><x-icon name="mic" class="w-5 h-5" x-show="voc.pause" /><x-icon name="pause" class="w-5 h-5" x-show="!voc.pause" /></button>
                    <button type="button" class="wa-envoyer" @click="vocEnvoyer()" aria-label="{{ __('Envoyer le message vocal') }}"><x-icon name="send" class="w-5 h-5" /></button>
                </div>
                <div class="wa-joindre" x-show="joindreOuvert" x-cloak @click.outside="joindreOuvert=false">
                    <label><input type="file" accept="image/*,video/*" multiple class="hidden" @change="choisirFichiers($event)"><span style="background:#7c3aed"><x-icon name="image" class="w-5 h-5" /></span>{{ __('Photos et vidéos') }}</label>
                    <label><input type="file" accept="image/*,video/*" capture="environment" class="hidden" @change="choisirFichiers($event)"><span style="background:#e11d48"><x-icon name="camera" class="w-5 h-5" /></span>{{ __('Appareil photo') }}</label>
                    <label><input type="file" multiple class="hidden" @change="choisirFichiers($event, true)"><span style="background:#2563eb"><x-icon name="file" class="w-5 h-5" /></span>{{ __('Document') }}</label>
                    <label><input type="file" accept="audio/*" class="hidden" @change="choisirFichiers($event)"><span style="background:#ea580c"><x-icon name="headphones" class="w-5 h-5" /></span>{{ __('Audio') }}</label>
                    <button type="button" @click="envoyerPosition()"><span style="background:#059669"><x-icon name="map-pin" class="w-5 h-5" /></span>{{ __('Position') }}</button>
                    <button type="button" @click="contactOuvrir()"><span style="background:#0891b2"><x-icon name="user" class="w-5 h-5" /></span>{{ __('Contact') }}</button>
                    <button type="button" @click="sondageOuvrir()"><span style="background:#ca8a04"><x-icon name="chart" class="w-5 h-5" /></span>{{ __('Sondage') }}</button>
                </div>
            </div>
        </footer>

        @include('messages._fenetres')
    </section>

    @include('messages._infos')
</div>
@endsection
