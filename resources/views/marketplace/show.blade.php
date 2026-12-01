{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title', $listing->title.' – Marketplace')
@section('content')
@php $mine = $listing->user_id === auth()->id(); @endphp
<div class="max-w-6xl mx-auto px-4 py-6" x-data="listingPage({{ $listing->id }}, {{ $saved ? 'true':'false' }})">
    <a href="{{ route('marketplace.index') }}" class="text-sm text-primary">← Marketplace</a>
    <div class="grid md:grid-cols-5 gap-6 mt-3">
        <div class="md:col-span-3" x-data="{i:0}">
            <div class="card card-flush overflow-hidden bg-hover aspect-4-3">
                @forelse($listing->images as $k=>$img)
                <img x-show="i==={{ $k }}" src="{{ $img->url }}" alt="" class="w-full h-full object-contain">
                @empty
                <img src="/images/placeholder.svg" alt="" class="w-full h-full object-contain">
                @endforelse
            </div>
            @if($listing->images->count() > 1)
            <div class="flex gap-2 mt-2 overflow-x-auto">
                @foreach($listing->images as $k=>$img)
                <button @click="i={{ $k }}" class="w-16 h-16 flex-shrink-0 rounded overflow-hidden" :class="i==={{ $k }}?'ring-primary ring-2':''"><img src="{{ $img->url }}" class="w-full h-full object-cover"></button>
                @endforeach
            </div>
            @endif
        </div>
        <div class="md:col-span-2 space-y-4">
            <div class="card card-body space-y-2">
                <h1 class="text-2xl font-bold">{{ $listing->title }}</h1>
                <div class="text-2xl font-black text-primary">{{ number_format($listing->price, 0, ',', ' ') }} {{ $listing->currency ?? 'XOF' }}
                    @if($listing->price_negotiable)<span class="badge badge-success align-middle">Négociable</span>@endif</div>
                <div class="text-sm text-muted">
                    {{ $conditions[$listing->condition] ?? '' }} @if($listing->location_name) · {{ $listing->location_name }} @endif · publié {{ $listing->created_at->diffForHumans() }} · {{ $listing->views_count }} vues
                </div>
                @if($listing->description)<p class="text-sm whitespace-pre-line pt-2">{{ $listing->description }}</p>@endif
            </div>

            <div class="card card-body flex items-center gap-3">
                <img src="{{ $listing->seller->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-md">
                <div class="flex-1"><a href="{{ route('profile.show', $listing->seller->username) }}" class="font-semibold">{{ $listing->seller->full_name }}</a>
                    <div class="text-xs text-muted">Membre depuis {{ $listing->seller->created_at->translatedFormat('F Y') }}</div></div>
            </div>

            @if($mine)
            <div class="card card-body space-y-2">
                <p class="font-semibold">Votre annonce · {{ $listing->offers->count() }} offre(s)</p>
                <div class="flex gap-2">
                    <button class="btn btn-ghost flex-1" @click="setStatus('sold')">Marquer vendu</button>
                    <button class="btn btn-danger flex-1" @click="remove()">Supprimer</button>
                </div>
            </div>
            @else
            <form class="card card-body space-y-2" @submit.prevent="offer()">
                <p class="font-semibold">Faire une offre</p>
                <input type="number" min="1" x-model="amount" class="input w-full" placeholder="Montant proposé (XOF)" required>
                <textarea x-model="message" class="textarea w-full" rows="2" placeholder="Message au vendeur (optionnel)"></textarea>
                <div class="flex gap-2">
                    <button class="btn btn-primary flex-1">Envoyer l'offre</button>
                    <button type="button" class="btn btn-ghost" @click="toggleSave()" x-text="saved ? '★ Enregistré' : '☆ Enregistrer'"></button>
                </div>
                <p x-show="msg" x-text="msg" class="text-sm text-primary"></p>
            </form>
            @endif
        </div>
    </div>

    @if($similar->count())
    <h2 class="text-lg font-bold mt-8 mb-3">Annonces similaires</h2>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        @foreach($similar as $s)
        <a href="{{ route('marketplace.show', $s) }}" class="card card-flush overflow-hidden">
            <div class="aspect-1-1 bg-hover"><img src="{{ $s->first_image_url ?? '/images/placeholder.svg' }}" class="w-full h-full object-cover"></div>
            <div class="p-2"><div class="font-bold text-sm">{{ number_format($s->price, 0, ',', ' ') }} XOF</div><div class="text-xs truncate-1">{{ $s->title }}</div></div>
        </a>
        @endforeach
    </div>
    @endif
</div>
@push('scripts')
<script>
function listingPage(id, saved){
    const h={'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,'Accept':'application/json','Content-Type':'application/json'};
    return {saved, amount:'', message:'', msg:'',
        async offer(){ const r=await fetch(`/marketplace/${id}/offer`,{method:'POST',headers:h,body:JSON.stringify({amount:this.amount,message:this.message})}); this.msg=r.ok?'Offre envoyée au vendeur.':'Impossible d\'envoyer l\'offre.'; if(r.ok){this.amount='';this.message='';} },
        async toggleSave(){ const r=await fetch(`/marketplace/${id}/save`,{method:this.saved?'DELETE':'POST',headers:h}); if(r.ok) this.saved=!this.saved; },
        async setStatus(st){ await fetch(`/marketplace/${id}`,{method:'PUT',headers:h,body:JSON.stringify({status:st})}); location.reload(); },
        async remove(){ if(!window.confirm('Supprimer cette annonce ?')) return; await fetch(`/marketplace/${id}`,{method:'DELETE',headers:h}); location.href='/marketplace/selling'; },
    };
}
</script>
@endpush
@endsection
