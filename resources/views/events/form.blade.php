@extends('layouts.app')
@section('title', $event ? 'Modifier l\'événement' : 'Créer un événement')
@section('content')
@php $v = fn ($k, $d = '') => old($k, $event?->{$k} ?? $d); $dt = fn ($d) => $d ? $d->format('Y-m-d\TH:i') : ''; @endphp
<div class="max-w-2xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">{{ $event ? 'Modifier l\'événement' : 'Créer un événement' }}</h1>
    <form class="card card-body space-y-4" enctype="multipart/form-data"
          x-data="{busy:false,err:'',type:@js($v('type','in_person')),paid:@js((bool) ($event?->is_paid)),mode:@js($event?->ticket_url ? 'external' : 'wallet'),owner:@js(($preset['eventable_type'] ?? null) ? ($preset['eventable_type'].':'.($preset['eventable_id'] ?? '')) : 'user')}"
          x-on:submit.prevent="busy=true;err='';const fd=new FormData($event.target);
              if(!paid){fd.delete('ticket_price');fd.delete('ticket_url');fd.set('is_paid','0')}else{fd.set('is_paid','1'); if(mode==='wallet')fd.delete('ticket_url'); else fd.delete('ticket_price')}
              @if(! $event) const [t,i]=owner.split(':'); fd.set('eventable_type',t); if(i)fd.set('eventable_id',i); @else fd.set('_method','PUT'); @endif
              fetch('{{ $event ? route('events.update', $event) : route('events.store') }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':window.csrfToken},body:fd}).then(async r=>{const d=await r.json().catch(()=>({}));if(r.ok)window.location='/events/'+d.slug;else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}}).catch(()=>{err='Erreur réseau';busy=false})">
        @if(! $event && ($pages->count() || $groups->count()))
        <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Organisé par') }}</label>
            <select x-model="owner" class="input-field">
                <option value="user">Moi ({{ auth()->user()->full_name }})</option>
                @foreach($pages as $p)<option value="page:{{ $p->id }}"><x-icon name="file" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Page : {{ $p->name }}</option>@endforeach
                @foreach($groups as $g)<option value="group:{{ $g->id }}"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Groupe : {{ $g->name }}</option>@endforeach
            </select></div>
        @endif
        <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Titre de l\'événement *') }}</label><input type="text" name="title" class="input-field" required maxlength="100" value="{{ $v('title') }}"></div>
        <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Photo de couverture') }}</label><input type="file" name="cover" accept="image/*" class="input-field"></div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Début *') }}</label><input type="datetime-local" name="starts_at" class="input-field" required value="{{ old('starts_at', $dt($event?->starts_at)) }}"></div>
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Fin') }}</label><input type="datetime-local" name="ends_at" class="input-field" value="{{ old('ends_at', $dt($event?->ends_at)) }}"></div>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Type') }}</label>
                <select name="type" class="input-field" x-model="type"><option value="in_person">{{ __('En personne') }}</option><option value="online">{{ __('En ligne') }}</option></select></div>
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Confidentialité') }}</label>
                <select name="privacy" class="input-field">@foreach(['public'=>'Public','friends'=>'Amis','private'=>'🔒 Privé (sur invitation)'] as $k=>$l)<option value="{{ $k }}" @selected($v('privacy','public')===$k)>{{ __($l) }}</option>@endforeach</select></div>
        </div>
        <div x-show="type==='in_person'"><label class="text-sm font-medium text-muted mb-1 block">{{ __('Lieu *') }}</label><input type="text" name="location_name" class="input-field" maxlength="200" value="{{ $v('location_name') }}" placeholder="{{ __('Nom du lieu ou ville') }}">
            <input type="text" name="location_address" class="input-field mt-2" maxlength="255" value="{{ $v('location_address') }}" placeholder="{{ __('Adresse (facultatif)') }}"></div>
        <div x-show="type==='online'" x-cloak><label class="text-sm font-medium text-muted mb-1 block">{{ __('Lien en ligne *') }}</label><input type="url" name="online_link" class="input-field" value="{{ $v('online_link') }}" placeholder="{{ __('https://meet.google.com/…') }}"></div>
        <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Description') }}</label><textarea name="description" class="textarea-field" rows="4" maxlength="10000">{{ $v('description') }}</textarea></div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Capacité (places)') }}</label><input type="number" name="ticket_quantity" min="1" class="input-field" value="{{ $v('ticket_quantity') }}" placeholder="{{ __('Illimitée') }}"></div>
            <label class="flex items-center gap-2 text-sm cursor-pointer self-end pb-3"><input type="checkbox" x-model="paid"> {{ __('Événement payant') }}</label>
        </div>
        <div x-show="paid" x-cloak class="space-y-2 rounded-lg bg-gray-50 p-3">
            <div class="flex gap-4 text-sm"><label><input type="radio" value="wallet" x-model="mode"> {{ __('Billet payé sur Attasa') }}</label><label><input type="radio" value="external" x-model="mode"> {{ __('Billetterie externe') }}</label></div>
            <div x-show="mode==='wallet'"><input type="number" name="ticket_price" min="{{ config('monetization.event_ticket_min') }}" class="input-field" value="{{ $v('ticket_price') ? (int) $v('ticket_price') : '' }}" placeholder="Prix du billet (XOF, min. {{ config('monetization.event_ticket_min') }})">
                <p class="text-xs text-muted mt-1">{{ __('Le montant est débité à l\'achat et mis de côté ; il vous est reversé (moins') }} {{ 100 - (int) round(config('monetization.event_ticket_share') * 100) }} {{ __('% de commission) au début de l\'événement, et remboursé si vous annulez.') }}</p></div>
            <div x-show="mode==='external'"><input type="url" name="ticket_url" class="input-field" value="{{ $v('ticket_url') }}" placeholder="{{ __('https://billetterie.exemple/…') }}"></div>
        </div>
        <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
        <button type="submit" class="btn-primary w-full py-3" :disabled="busy">{{ $event ? 'Enregistrer' : 'Créer l\'événement' }}</button>
    </form>
</div>
@endsection
