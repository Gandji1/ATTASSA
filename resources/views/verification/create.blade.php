@extends('layouts.app')
@section('title','Badge de vérification')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6" x-data="{busy:false, err:''}">
    <h1 class="text-2xl font-bold mb-1"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Badge de vérification') }}</h1>
    <p class="text-muted text-sm mb-5">{{ __('Le badge confirme que votre compte est authentique. Vos pièces sont lues uniquement par notre équipe et supprimées dès la décision.') }}</p>
    @if(session('success'))<div class="mb-4 p-3 rounded-xl bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif

    @if(auth()->user()->is_verified)
        <div class="card text-center py-8"><div class="text-4xl mb-2"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div><p class="font-semibold">{{ __('Votre compte est vérifié.') }}</p></div>
    @elseif($last && $last->status === 'pending')
        <div class="card text-center py-8"><div class="text-4xl mb-2">⏳</div><p class="font-semibold">{{ __('Demande en cours d\'examen') }}</p><p class="text-sm text-muted">Envoyée {{ $last->created_at->diffForHumans() }}.</p></div>
    @else
        @if($last && $last->status === 'rejected')
            <div class="mb-4 p-3 rounded-xl bg-red-50 text-red-800 text-sm">Votre dernière demande a été refusée{{ $last->admin_note ? ' : '.$last->admin_note : '.' }}
                @unless($canApply) Vous pourrez en déposer une nouvelle {{ $last->reviewed_at->addDays($cooldown)->diffForHumans() }}.@endunless</div>
        @endif
        @if($canApply)
        <form class="card card-body space-y-3" enctype="multipart/form-data"
              @submit.prevent="busy=true;err='';fetch('{{ route('verification.store') }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:new FormData($event.target)}).then(async r=>{const d=await r.json();if(r.ok)location.reload();else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}}).catch(()=>{err=trad('Réseau indisponible');busy=false})">
            <select name="category" class="input-field" required>@foreach($categories as $k=>$l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            <textarea name="reason" rows="4" minlength="30" maxlength="2000" class="textarea-field" placeholder="{{ __('Pourquoi votre compte doit-il être vérifié ? (liens, presse, activité…)') }}" required></textarea>
            <label class="text-sm text-muted block">{{ __('Pièce d\'identité officielle (jpg, png, pdf — 5 Mo max)') }}<input type="file" name="id_document" accept=".jpg,.jpeg,.png,.pdf" class="input-field" required></label>
            <label class="text-sm text-muted block">{{ __('Justificatifs complémentaires (jusqu\'à 3, facultatif)') }}<input type="file" name="proof[]" multiple accept=".jpg,.jpeg,.png,.pdf" class="input-field"></label>
            <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
            <button class="btn-primary w-full py-3" :disabled="busy">{{ __('Envoyer ma demande') }}</button>
        </form>
        @endif
    @endif
</div>
@endsection
