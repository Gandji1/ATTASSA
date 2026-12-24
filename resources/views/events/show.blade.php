@extends('layouts.app')
@section('title', $event->title)
@section('content')
@php
    $over = $event->isOver(); $open = ! $event->is_cancelled && ! $over;
    $full = $spotsLeft !== null && $spotsLeft <= 0 && $userStatus !== 'going';
    $owner = $event->eventable_type === \App\Models\Page::class || $event->eventable_type === \App\Models\Group::class ? $event->eventable : null;
@endphp
<div class="max-w-3xl mx-auto px-4 py-6"
     x-data="{ status: @js($userStatus), going: {{ (int) $event->going_count }}, interested: {{ (int) $event->interested_count }}, ticket: @js($hasTicket), busy:false, err:'',
        async rsvp(s){ if(this.busy) return; this.busy=true; try{ const d=await act('{{ route('events.rsvp', $event) }}','POST',{status:s}); this.status=d.status; this.going=d.counts.going; this.interested=d.counts.interested; if(s==='not_going') this.ticket=false; toast('Réponse enregistrée','success'); }catch(e){} this.busy=false },
        async buy(){ if(this.busy) return; if(!confirm('Acheter ce billet {{ number_format((float) $event->ticket_price, 0, ',', ' ') }} XOF ? Le montant est débité de votre portefeuille (remboursé si l\'événement est annulé).')) return; this.busy=true; try{ const d=await act('{{ route('events.ticket', $event) }}'); this.ticket=true; this.status='going'; this.going=d.counts.going; toast('Billet acheté, à bientôt !','success'); }catch(e){} this.busy=false },
        async leave(){ if(this.ticket && !confirm('Vous retirer ? Votre billet sera remboursé sur votre portefeuille.')) return; await this.rsvp('not_going') }
     }">
    <img src="{{ $event->cover_url }}" alt="" class="w-full h-64 object-cover rounded-xl mb-6">

    @if($event->is_cancelled)
    <div class="card card-body mb-4 border border-red-200 bg-red-50 text-red-700 text-sm" data-testid="cancelled">
        <strong>{{ __('Cet événement est annulé.') }}</strong>@if($event->cancel_reason) {{ $event->cancel_reason }}@endif
    </div>
    @endif

    <div class="card card-body mb-4">
        <div class="flex items-start justify-between gap-2">
            <h1 class="text-2xl font-bold mb-2">{{ $event->title }}</h1>
            @if($canEdit)
            <div class="relative" x-data="{m:false}" x-on:click.outside="m=false">
                <button type="button" class="btn btn-icon btn-ghost" x-on:click="m=!m" aria-label="{{ __('Gérer l\'événement') }}"><x-icon name="settings" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>
                <div x-show="m" x-cloak class="dropdown-menu" style="min-width:14rem" x-on:click="m=false">
                    @if(! $event->is_cancelled)<a href="{{ route('events.edit', $event) }}" class="dropdown-item"><x-icon name="pencil" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Modifier') }}</a>@endif
                    @if($open)<button type="button" class="dropdown-item danger" onclick="const r=prompt('Motif de l\'annulation (facultatif) — les billets seront remboursés :');if(r===null)return;act('{{ route('events.cancel', $event) }}','POST',{reason:r||null}).then(()=>location.reload())"><x-icon name="ban" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Annuler l\'événement') }}</button>@endif
                    @if($event->is_cancelled && ! $event->hasStarted())<button type="button" class="dropdown-item" onclick="act('{{ route('events.restore', $event) }}').then(()=>location.reload())">{{ __('↩️ Rétablir') }}</button>@endif
                    @if($canDelete)<button type="button" class="dropdown-item danger" onclick="if(confirm('Supprimer définitivement cet événement ? Les billets seront remboursés.'))act('{{ route('events.destroy', $event) }}','DELETE').then(()=>location.href='{{ route('events.index') }}')"><x-icon name="trash" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Supprimer') }}</button>@endif
                </div>
            </div>
            @endif
        </div>
        <div class="space-y-2 text-sm">
            <div class="flex items-center gap-2"><span class="text-xl"><x-icon name="calendar" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ $event->starts_at->translatedFormat('l d F Y') }} à {{ $event->starts_at->format('H:i') }}@if($event->ends_at) – {{ $event->ends_at->isSameDay($event->starts_at) ? $event->ends_at->format('H:i') : $event->ends_at->translatedFormat('d F H:i') }}@endif</span></div>
            @if($event->type === 'in_person' && ($event->location_name || $event->location_address))<div class="flex items-center gap-2"><span class="text-xl"><x-icon name="map-pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ $event->location_name }}@if($event->location_address) · {{ $event->location_address }}@endif</span></div>@endif
            @if($event->type === 'online')<div class="flex items-center gap-2"><span class="text-xl"><x-icon name="globe" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>@if($userStatus === 'going' || $canEdit)<a href="{{ $event->online_link }}" class="text-accent hover:underline" target="_blank" rel="noopener noreferrer">{{ __('Lien de connexion') }}</a>@else<span class="text-muted">{{ __('En ligne — le lien est visible une fois votre participation confirmée') }}</span>@endif</div>@endif
            <div class="flex items-center gap-2"><span class="text-xl"><x-icon name="user" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>Organisé par
                @if($owner)<a href="{{ $event->eventable_type === \App\Models\Page::class ? route('pages.show', $owner) : '/groups/'.$owner->slug }}" class="text-accent hover:underline">{{ $owner->name }}</a>@else<a href="/{{ $event->organizer->username }}" class="text-accent hover:underline">{{ $event->organizer->full_name }}</a>@endif
                @foreach($event->coOrganizers as $co) · <a href="/{{ $co->user->username }}" class="text-accent hover:underline">{{ $co->user->full_name }}</a>@endforeach</span></div>
            <div class="flex items-center gap-2"><span class="text-xl"><x-icon :name="['public'=>'globe','friends'=>'users','private'=>'lock'][$event->privacy]" class="w-5 h-5" /></span><span>{{ ['public'=>'Événement public','friends'=>'Réservé aux amis de l\'organisateur','private'=>'Privé — sur invitation'][$event->privacy] }}</span></div>
            @if($event->needsTicket())<div class="flex items-center gap-2"><span class="text-xl"><x-icon name="ticket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ __('Billet :') }} <strong>{{ number_format((float) $event->ticket_price, 0, ',', ' ') }} XOF</strong>@if($spotsLeft !== null) · {{ $spotsLeft }} place(s) restante(s)@endif</span></div>
            @elseif($event->is_paid && $event->ticket_url)<div class="flex items-center gap-2"><span class="text-xl"><x-icon name="ticket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><a href="{{ $event->ticket_url }}" target="_blank" rel="noopener noreferrer nofollow" class="text-accent hover:underline">{{ __('Billetterie externe') }}</a></div>
            @elseif($spotsLeft !== null)<div class="flex items-center gap-2"><span class="text-xl"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ $spotsLeft }} place(s) restante(s) sur {{ $event->ticket_quantity }}</span></div>@endif
        </div>

        {{-- Participation --}}
        @if($open)
        <div class="flex flex-wrap gap-3 mt-4 items-center">
            @if($event->needsTicket() && $event->user_id !== auth()->id())
                <template x-if="!ticket"><button type="button" class="btn-primary" x-on:click="buy()" :disabled="busy || {{ $full ? 'true' : 'false' }}">{{ $full ? 'Complet' : 'Acheter mon billet' }}</button></template>
                <template x-if="ticket"><span class="badge" data-testid="has-ticket"><x-icon name="ticket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Billet acheté') }}</span></template>
            @else
                <button type="button" x-on:click="rsvp('going')" :disabled="busy || {{ $full ? 'true' : 'false' }}" :class="status==='going' ? 'btn-primary' : 'btn-ghost'">{{ $full ? 'Complet' : 'J\'y vais' }}</button>
            @endif
            @if(! $event->needsTicket() || $event->user_id === auth()->id())
            <button type="button" x-on:click="rsvp('interested')" :disabled="busy" :class="status==='interested' ? 'ring-2 ring-primary btn-ghost' : 'btn-ghost'"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Intéressé(e)') }}</button>
            @endif
            <button type="button" x-show="status==='going' || status==='interested'" x-cloak x-on:click="leave()" :disabled="busy" class="btn-ghost">{{ __('✗ Me retirer') }}</button>
            <a href="{{ route('events.ics', $event) }}" class="btn-ghost" title="{{ __('Ajouter à mon agenda') }}"><x-icon name="calendar" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Agenda') }}</a>
        </div>
        <p class="text-xs text-muted mt-2" x-show="ticket" x-cloak>{{ __('Remboursement possible jusqu\'à') }} {{ $refundHours }} {{ __('h avant le début.') }}</p>
        @elseif($over && ! $event->is_cancelled)
        <p class="text-sm text-muted mt-3">{{ __('Cet événement est terminé.') }}</p>
        @endif
        <div class="flex gap-4 text-sm text-muted mt-3">
            <span><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <span x-text="going">{{ $event->going_count }}</span> {{ __('y vont') }}</span>
            <span><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <span x-text="interested">{{ $event->interested_count }}</span> {{ __('intéressé(s)') }}</span>
            @if($friendsGoing)<span><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $friendsGoing }} {{ __('ami(s)') }}</span>@endif
        </div>
    </div>

    @if($event->description)
    <div class="card card-body mb-4"><h3 class="font-bold mb-2">{{ __('Description') }}</h3><p class="text-sm whitespace-pre-line">{{ $event->description }}</p></div>
    @endif

    @if($going->count())
    <div class="card card-body mb-4" x-data="{all:false,list:[],tab:'going',async load(s){ this.tab=s; const d=await act('{{ route('events.guests', $event) }}?status='+s,'GET',null,{silent:true}); this.list=d.data; this.all=true }}">
        <div class="flex items-center justify-between mb-3"><h3 class="font-bold">{{ __('Participants') }}</h3>
            <span class="text-sm"><button type="button" class="text-primary hover:underline" x-on:click="load('going')">{{ __('Tout voir') }}</button>@if($canEdit) · <button type="button" class="text-primary hover:underline" x-on:click="load('invited')">{{ __('Invités') }}</button>@endif</span></div>
        <div class="flex flex-wrap gap-3" x-show="!all">
            @foreach($going as $g)
            <a href="/{{ $g->user->username }}" title="{{ $g->user->full_name }}" class="flex flex-col items-center gap-1 w-16 text-center"><img src="{{ $g->user->avatar_url }}" class="avatar avatar-md" alt=""><span class="text-xs truncate w-full">{{ $g->user->first_name }}</span></a>
            @endforeach
        </div>
        <ul x-show="all" x-cloak class="text-sm divide-y"><template x-for="u in list" :key="u.id"><li class="py-2 flex items-center gap-2"><img :src="u.avatar_url" class="avatar avatar-sm" alt=""><a :href="'/'+u.username" x-text="u.name" class="hover:underline"></a><span x-show="u.ticket_paid" class="badge ml-auto"><x-icon name="ticket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span></li></template><li x-show="!list.length" class="py-2 text-muted">{{ __('Personne pour l\'instant.') }}</li></ul>
    </div>
    @endif

    @if($canEdit && $open)
    {{-- Invitations + co-organisateurs --}}
    <div class="card card-body mb-4 space-y-3" x-data="{q:'',res:[],sel:[],msg:'',
            async search(){ try{ this.res = await act('{{ route('events.invitable', $event) }}?q='+encodeURIComponent(this.q),'GET',null,{silent:true}) }catch(e){} },
            async send(){ if(!this.sel.length) return; try{ const d=await act('{{ route('events.invite', $event) }}','POST',{user_ids:this.sel}); this.msg=d.invited+' invitation(s) envoyée(s)'; this.sel=[]; this.search() }catch(e){} },
            async addCo(id){ try{ await act('{{ route('events.co.add', $event) }}','POST',{user_id:id}); location.reload() }catch(e){} }}" x-init="search()">
        <h3 class="font-bold">{{ __('Inviter des amis') }}</h3>
        <input type="text" x-model="q" x-on:input.debounce.300ms="search()" class="input-field" placeholder="{{ __('Rechercher parmi vos amis…') }}">
        <ul class="text-sm max-h-48 overflow-y-auto"><template x-for="u in res" :key="u.id"><li class="py-1 flex items-center gap-2"><label class="flex items-center gap-2 flex-1"><input type="checkbox" :value="u.id" x-model.number="sel"><img :src="u.avatar_url" class="avatar avatar-sm" alt=""><span x-text="u.name"></span></label>@if($canManage)<button type="button" class="text-xs text-primary hover:underline" x-on:click="addCo(u.id)">{{ __('Co-organisateur') }}</button>@endif</li></template><li x-show="!res.length" class="text-muted py-1">{{ __('Aucun ami à inviter.') }}</li></ul>
        <div class="flex items-center gap-3"><button type="button" class="btn-primary text-sm" x-on:click="send()" :disabled="!sel.length">{{ __('Inviter (') }}<span x-text="sel.length">0</span>)</button><span class="text-sm text-green-600" x-text="msg"></span></div>
        @if($canManage && $event->coOrganizers->count())
        <div class="text-sm"><p class="font-semibold mb-1">{{ __('Co-organisateurs') }}</p>@foreach($event->coOrganizers as $co)<div class="flex items-center gap-2 py-1"><span>{{ $co->user->full_name }}</span><button type="button" class="text-xs text-red-600 hover:underline ml-auto" onclick="act('{{ route('events.co.remove', [$event, $co->user_id]) }}','DELETE').then(()=>location.reload())">{{ __('Retirer') }}</button></div>@endforeach</div>
        @endif
    </div>
    @endif

    @if(! $canEdit)
    <div class="text-right"><button type="button" class="text-xs text-muted hover:underline" onclick="reportContent('App\\Models\\Event',{{ $event->id }})"><x-icon name="flag" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Signaler cet événement') }}</button></div>
    @endif
</div>
@endsection
