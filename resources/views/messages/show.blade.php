@extends('layouts.app')
@section('no_back', true)
@section('no_bottom_nav', '1')
@section('title','Messages')
@section('content')
@php
$other = $conversation->type === 'private' ? $conversation->participants->firstWhere('id','!=',auth()->id()) : null;
@endphp
<div class="flex h-[calc(100dvh-3.5rem)]" x-data="messenger({{ $conversation->id }}, {{ auth()->id() }}, {{ $conversation->type === 'group' ? 'true' : 'false' }})">
    {{-- En-tête --}}
    <div class="flex-1 flex flex-col">
        <div x-data="convPanel({{ $conversation->id }}, {{ $conversation->type === 'group' ? 'true' : 'false' }})" x-init="load()">
        <div class="flex items-center gap-3 p-3 border-b shadow-sm" style="border-color:var(--c-border);background:var(--c-card)">
            <a href="{{ route('messages.index') }}" class="btn-ghost p-2" title="{{ __('Retour aux messages') }}" aria-label="{{ __('Retour aux messages') }}"><x-icon name="arrow-left" class="w-5 h-5" /></a>
            <img src="{{ $other?->avatar_url ?? $conversation->avatar_url ?? asset('images/default-group.svg') }}" class="avatar avatar-md">
            <div class="flex-1 min-w-0">
                <p class="font-bold truncate" x-text="info.name || @js($other?->full_name ?? $conversation->name)">{{ $other?->full_name ?? $conversation->name }}</p>
                <p class="text-xs text-muted" x-show="partnerTyping">{{ __('En train d\'écrire…') }}</p>
                @if($other)<p class="text-xs" :class="'{{ $other->is_online ? 'text-green-500' : 'text-muted' }}'">{{ $other->is_online ? 'En ligne' : ($other->last_seen_at ? 'Vu '.\Carbon\Carbon::parse($other->last_seen_at)->diffForHumans() : 'Hors ligne') }}</p>
                @else<p class="text-xs text-muted" x-show="!partnerTyping"><span x-text="(info.members||[]).length"></span> {{ __('membres') }}</p>@endif
            </div>
            {{-- Actions d'appel --}}
            <a href="#" class="btn-ghost p-2" title="{{ __('Appel audio') }}" @click.prevent="$dispatch('start-call',{conversation_id:{{ $conversation->id }},type:'audio'})" aria-label="{{ __('Appel audio') }}"><x-icon name="phone" class="w-5 h-5" /></a>
            <a href="#" class="btn-ghost p-2" title="{{ __('Appel vidéo') }}" @click.prevent="$dispatch('start-call',{conversation_id:{{ $conversation->id }},type:'video'})" aria-label="{{ __('Appel vidéo') }}"><x-icon name="video" class="w-5 h-5" /></a>
            <button type="button" class="btn-ghost p-2" title="{{ __('Informations et réglages') }}" @click="open=true" aria-label="{{ __('Informations') }}"><x-icon name="info" class="w-5 h-5" /></button>
        </div>
        {{-- Discussion d'une annonce Marketplace : le produit reste sous les yeux --}}
        @if($conversation->listing)
        @php($lst = $conversation->listing)
        <a href="{{ $lst->trashed() ? '#' : route('marketplace.show', $lst) }}" class="flex items-center gap-3 px-4 py-2 border-b" style="border-color:var(--c-border);background:var(--c-card)">
            @if($lst->first_image_url)<img src="{{ $lst->first_image_url }}" alt="" class="w-11 h-11 rounded-lg object-cover flex-shrink-0">@endif
            <span class="flex-1 min-w-0">
                <span class="block text-sm font-semibold truncate">{{ $lst->title }}</span>
                <span class="block text-xs text-muted">{{ number_format((float) $lst->price, 0, ',', ' ') }} {{ $lst->currency ?: 'XOF' }} · {{ $lst->trashed() ? 'Annonce supprimée' : (\App\Models\MarketplaceListing::STATUSES[$lst->status] ?? $lst->status) }}</span>
            </span>
            <span class="text-xs text-primary flex-shrink-0">{{ __('Voir l\'annonce') }}</span>
        </a>
        @endif
        {{-- Messages épinglés --}}
        <div x-show="(info.pinned||[]).length" x-cloak class="px-4 py-2 text-xs border-b flex items-center gap-2" style="border-color:var(--c-border);background:var(--c-card)">
            <span><x-icon name="pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span class="truncate flex-1" x-text="info.pinned[0]?.text"></span>
            <span x-show="info.pinned.length>1" class="text-muted" x-text="'+'+(info.pinned.length-1)"></span>
        </div>
        {{-- Panneau d'informations --}}
        <div x-show="open" x-cloak class="fixed inset-0 z-50 flex justify-end" style="background:rgba(0,0,0,.4)" @click.self="open=false" @keydown.escape.window="open=false">
            <div class="w-full max-w-sm h-full overflow-y-auto p-4" style="background:var(--c-card)">
                <div class="flex items-center justify-between mb-4"><h3 class="font-bold text-lg">{{ __('Informations') }}</h3><button type="button" class="btn-ghost p-1" @click="open=false">✕</button></div>
                <p class="text-sm text-red-600 mb-2" x-text="err" x-show="err"></p>
                <div class="flex gap-2 mb-4">
                    <button type="button" class="btn-ghost flex-1 text-sm" @click="toggleMute()" x-text="info.is_muted?'Réactiver les notifications':'Mettre en sourdine'"></button>
                    <button type="button" class="btn-ghost flex-1 text-sm" @click="toggleArchive()" x-text="info.is_archived?'Désarchiver':trad('Archiver')"></button>
                </div>
                <template x-if="isGroup">
                    <div>
                        <div x-show="info.my_role==='admin'" class="space-y-2 mb-4 p-3 rounded-xl bg-surface">
                            <p class="text-xs font-semibold">{{ __('Réglages du groupe') }}</p>
                            <input type="text" x-model="form.name" maxlength="100" class="input-field text-sm" placeholder="{{ __('Nom du groupe') }}">
                            <textarea x-model="form.description" maxlength="500" rows="2" class="textarea-field text-sm" placeholder="{{ __('Description') }}"></textarea>
                            <input type="file" accept="image/png,image/jpeg,image/webp" x-ref="avatar" class="text-xs">
                            <button type="button" class="btn-primary w-full text-sm" @click="save()">{{ __('Enregistrer') }}</button>
                        </div>
                        <p x-show="info.description" class="text-sm text-muted mb-3" x-text="info.description"></p>
                        <div x-show="info.invite_url" class="mb-4 p-3 rounded-xl bg-surface">
                            <p class="text-xs font-semibold mb-1">{{ __('Lien d\'invitation') }}</p>
                            <input type="text" readonly :value="info.invite_url" class="input-field text-xs" @focus="$event.target.select()">
                            <div class="flex gap-2 mt-2">
                                <button type="button" class="btn-ghost flex-1 text-xs" @click="navigator.clipboard.writeText(info.invite_url);toast('Lien copié','success')">{{ __('Copier') }}</button>
                                <button type="button" class="btn-ghost flex-1 text-xs" @click="if(confirm('L\'ancien lien ne fonctionnera plus. Continuer ?'))resetLink()">{{ __('Régénérer') }}</button>
                            </div>
                        </div>
                        <div x-show="info.my_role==='admin'" class="mb-4">
                            <p class="text-xs font-semibold mb-1">{{ __('Ajouter des membres') }}</p>
                            <input type="search" x-model="cq" @input.debounce.300ms="loadContacts()" @focus="loadContacts()" class="input-field text-sm" placeholder="{{ __('Rechercher un membre') }}" maxlength="100">
                            <div class="max-h-40 overflow-y-auto mt-1">
                                <template x-for="u in contacts" :key="u.id">
                                    <button type="button" class="w-full flex items-center gap-2 p-2 text-left hover:bg-surface rounded-lg" @click="addMember(u)">
                                        <img :src="u.avatar_url||'/images/default-avatar.svg'" class="avatar avatar-sm"><span class="text-sm flex-1 truncate" x-text="u.name"></span><span class="text-primary text-xs">{{ __('Ajouter') }}</span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <p class="text-xs font-semibold mb-1" x-text="'Membres ('+(info.members||[]).length+')'"></p>
                        <template x-for="m in (info.members||[])" :key="m.id">
                            <div class="flex items-center gap-2 py-1.5">
                                <img :src="m.avatar_url||'/images/default-avatar.svg'" class="avatar avatar-sm">
                                <a :href="'/'+m.username" class="text-sm flex-1 truncate hover:underline" x-text="m.name+(m.is_me?' (vous)':'')"></a>
                                <span x-show="m.role==='admin'" class="text-[10px] px-1.5 py-0.5 rounded-full bg-primary/10 text-primary">{{ __('Admin') }}</span>
                                <template x-if="info.my_role==='admin' && !m.is_me">
                                    <span class="flex gap-1">
                                        <button type="button" class="text-xs text-primary" @click="setRole(m, m.role==='admin'?'member':'admin')" x-text="m.role==='admin'?'Rétrograder':'Promouvoir'"></button>
                                        <button type="button" class="text-xs text-red-500" @click="if(confirm('Retirer '+m.name+' du groupe ?'))removeMember(m)">{{ __('Retirer') }}</button>
                                    </span>
                                </template>
                            </div>
                        </template>
                        <button type="button" class="btn-ghost w-full mt-4 text-red-500" @click="if(confirm('Quitter ce groupe ?'))leave()"><x-icon name="log-out" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Quitter le groupe') }}</button>
                    </div>
                </template>
            </div>
        </div>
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
                            <template x-if="msg.type==='audio'">
                                <div class="flex items-center gap-2">
                                    <audio :src="msg.attachment_url" controls preload="metadata" class="max-w-full"></audio>
                                    <span x-show="msg.duration" class="text-[11px] text-muted" x-text="Math.floor(msg.duration/60)+':'+String(msg.duration%60).padStart(2,'0')"></span>
                                </div>
                            </template>
                            <template x-if="msg.type==='file'"><a :href="msg.attachment_url" target="_blank" rel="noopener" class="underline" x-text="(msg.attachment_name||'Fichier')"></a></template>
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
                            <button type="button" @click="pickerFor = pickerFor===msg.id ? null : msg.id" title="{{ __('Réagir') }}">😊</button>
                            <button type="button" @click="setReply(msg)" title="{{ __('Répondre') }}">↩</button>
                            <button type="button" @click="act('/message/'+msg.id+'/pin','POST').then(()=>{toast('Message épinglé','success');$dispatch('pins-changed')}).catch(()=>{})" title="{{ __('Épingler') }}"><x-icon name="pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>
                            <button type="button" @click="if(confirm('Supprimer ce message pour vous ? Les autres membres le verront toujours.'))remove(msg,false)" title="{{ __('Supprimer pour moi') }}" data-del-me><x-icon name="trash" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>
                            <button type="button" x-show="msg.sender_id==={{ auth()->id() }}" @click="if(confirm('Supprimer pour tout le monde ?'))remove(msg,true)" title="{{ __('Supprimer pour tout le monde') }}" data-del-all><x-icon name="ban" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>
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
                <span>{{ __('↩ Réponse à') }} <strong x-text="replyTo?.sender?.first_name"></strong> : <span x-text="(replyTo?.content||'[Pièce jointe]').substring(0,60)"></span></span>
                <button type="button" @click="replyTo=null">✕</button>
            </div>
            <div x-show="attachments.length" x-cloak class="flex flex-wrap gap-2 mb-2">
                <template x-for="(f,i) in attachments" :key="i"><span class="text-xs px-2 py-1 rounded-full bg-surface"><x-icon name="paperclip" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <span x-text="f.name"></span> <button type="button" @click="removeFile(i)">✕</button></span></template>
            </div>
            @if($conversation->listing && ! $conversation->listing->trashed() && $conversation->listing->user_id !== auth()->id())
            {{-- Même logique que sur l'annonce : l'acheteur touche une question au lieu de la taper --}}
            <div class="flex gap-2 overflow-x-auto hide-scroll pb-2 -mx-1 px-1">
                @foreach($conversation->listing->questionsRapides() as $question)
                <button type="button" class="quick-ask flex-shrink-0" :disabled="sending"
                        @click="newMessage = @js($question); send()">{{ $question }}</button>
                @endforeach
            </div>
            @endif
            <div class="flex items-end gap-2">
                <label class="btn-ghost p-2 cursor-pointer flex-shrink-0">
                    <input type="file" multiple class="hidden" @change="addFiles"><x-icon name="paperclip" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" />                 </label>
                {{-- Message vocal : on appuie, on parle, on renvoie. Beaucoup préfèrent parler qu'écrire. --}}
                <button type="button" x-show="!voc.on" @click="vocDemarrer()" class="btn-ghost p-2 flex-shrink-0" title="{{ __('Enregistrer un message vocal') }}" aria-label="{{ __('Enregistrer un message vocal') }}">
                    <x-icon name="mic" class="w-5 h-5" />
                </button>
                <span x-show="!voc.on" class="flex-1 flex"><textarea x-ref="input" x-model="newMessage" @keydown="onKeydown($event)" placeholder="{{ __('Aa') }}" rows="1" class="textarea-field w-full rounded-2xl resize-none max-h-32" style="min-height:40px"></textarea></span>
                {{-- Pendant l'enregistrement : la durée, l'envoi et l'annulation remplacent la zone de texte --}}
                <div x-show="voc.on" x-cloak class="flex items-center gap-2 flex-1 px-3 py-2 rounded-2xl" style="background:var(--c-hover)">
                    <span class="w-2.5 h-2.5 rounded-full" style="background:#dc2626;animation:pulse 1s infinite"></span>
                    <span class="text-sm font-semibold" x-text="'Enregistrement… ' + Math.floor(voc.secondes/60) + ':' + String(voc.secondes%60).padStart(2,'0')"></span>
                    <button type="button" class="btn-ghost text-sm ml-auto" @click="vocAnnuler()">{{ __('Annuler') }}</button>
                </div>
                <button type="button" x-show="voc.on" x-cloak @click="vocEnvoyer()" class="btn-primary p-2.5 rounded-full flex-shrink-0" title="{{ __('Envoyer le message vocal') }}" aria-label="{{ __('Envoyer le message vocal') }}">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
                </button>
                <button type="button" x-show="!voc.on" @click="send()" :disabled="(!newMessage.trim()&&!attachments.length)||sending" class="btn-primary p-2.5 rounded-full flex-shrink-0">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
                </button>
            </div>
        </div>
    </div>
</div>
<script>
function convPanel(id, isGroup){
    const csrf=document.querySelector('meta[name=csrf-token]').content;
    const call=async(url,method='GET',body,isForm=false)=>{const h={'Accept':'application/json','X-CSRF-TOKEN':csrf};if(body&&!isForm)h['Content-Type']='application/json';const r=await fetch(url,{method,headers:h,body:body?(isForm?body:JSON.stringify(body)):undefined});const d=await r.json().catch(()=>({}));if(!r.ok)throw new Error(d.message||(d.errors?Object.values(d.errors)[0][0]:'Action impossible.'));return d;};
    return {
        isGroup, open:false, info:{members:[],pinned:[]}, form:{name:'',description:''}, cq:'', contacts:[], err:'',
        async load(){ try{ this.info=await call('/conversations/'+id+'/info'); this.form={name:this.info.name||'',description:this.info.description||''}; }catch(e){} window.addEventListener('pins-changed',()=>this.load()); },
        async run(fn){ this.err=''; try{ await fn(); await this.load(); }catch(e){ this.err=e.message; } },
        toggleMute(){ return this.run(()=>call('/conversations/'+id+'/mute','POST')); },
        toggleArchive(){ return this.run(async()=>{ await call('/conversations/'+id+'/archive','POST',{archived:!this.info.is_archived}); if(!this.info.is_archived) window.location='/messages'; }); },
        save(){ return this.run(async()=>{ const f=new FormData(); f.append('name',this.form.name); f.append('description',this.form.description||''); const a=this.$refs.avatar.files[0]; if(a)f.append('avatar',a); await call('/conversations/'+id+'/update','POST',f,true); toast('Groupe mis à jour','success'); }); },
        resetLink(){ return this.run(()=>call('/conversations/'+id+'/link/reset','POST')); },
        async loadContacts(){ try{ const ex=(this.info.members||[]).map(m=>m.id); const qs=ex.map(i=>'exclude[]='+i).join('&'); this.contacts=await call('/conversations/contacts?q='+encodeURIComponent(this.cq.trim())+'&'+qs); }catch(e){ this.contacts=[]; } },
        addMember(u){ return this.run(async()=>{ await call('/conversations/'+id+'/members','POST',{member_ids:[u.id]}); toast(u.name+' ajouté','success'); await this.loadContacts(); }); },
        removeMember(m){ return this.run(()=>call('/conversations/'+id+'/members/'+m.id,'DELETE')); },
        setRole(m,role){ return this.run(()=>call('/conversations/'+id+'/members/'+m.id+'/role','POST',{role})); },
        leave(){ return this.run(async()=>{ await call('/conversations/'+id+'/leave','POST'); window.location='/messages'; }); },
    };
}
</script>
@endsection
