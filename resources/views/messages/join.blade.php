@extends('layouts.app')
@section('title','Rejoindre le groupe')
@section('content')
<div class="max-w-md mx-auto px-4 py-12 text-center" x-data="{busy:false, err:''}">
    <img src="{{ $conversation->avatar_url ?? asset('images/default-group.svg') }}" class="avatar avatar-xl mx-auto mb-4" alt="">
    <h1 class="text-2xl font-bold mb-1">{{ $conversation->name }}</h1>
    <p class="text-muted mb-1">{{ $count }} membre{{ $count > 1 ? 's' : '' }}</p>
    @if($conversation->description)<p class="text-sm mb-4">{{ $conversation->description }}</p>@endif
    @if($already)
        <a href="{{ route('messages.show', $conversation) }}" class="btn-primary px-6">{{ __('Ouvrir la conversation') }}</a>
    @else
        <p class="text-sm text-red-600 mb-3" x-text="err" x-show="err"></p>
        <button type="button" class="btn-primary px-6 py-3" :disabled="busy" @click="busy=true;err='';fetch('{{ route('conversations.join', $token) }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(async r=>{const d=await r.json().catch(()=>({}));if(r.ok){window.location=d.url}else{err=d.message||'Impossible de rejoindre ce groupe.';busy=false}}).catch(()=>{err='Réseau indisponible, réessayez.';busy=false})">{{ __('Rejoindre le groupe') }}</button>
    @endif
</div>
@endsection
