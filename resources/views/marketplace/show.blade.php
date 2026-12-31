@extends('layouts.app')
@section('title', $listing->title.' – Marketplace')
@section('content')
@php
    $statusLabels = \App\Models\MarketplaceListing::STATUSES;
    $offerLabels = \App\Models\MarketplaceOffer::STATUS_LABELS;
    $fmt = fn ($v) => number_format((float) $v, 0, ',', ' ');
@endphp
<div class="max-w-6xl mx-auto px-4 py-6" x-data="listingPage({{ $listing->id }}, {{ $saved ? 'true':'false' }}, {{ (int) $listing->price }})">
    <a href="{{ route('marketplace.index') }}" class="text-sm text-primary">{{ __('← Marketplace') }}</a>
    <div class="grid md:grid-cols-5 gap-6 mt-3">
        <div class="md:col-span-3" x-data="{i:0}">
            <div class="card card-flush overflow-hidden bg-hover aspect-4-3" style="position:relative">
                @forelse($listing->images as $k=>$img)
                @if($img->isVideo())
                <video x-show="i==={{ $k }}" src="{{ $img->url }}" poster="{{ $img->thumbnail_url }}" controls playsinline preload="metadata" class="w-full h-full object-contain"></video>
                @else
                <img x-show="i==={{ $k }}" src="{{ $img->affichage_url }}" alt="" class="w-full h-full object-contain" loading="lazy" decoding="async">
                @endif
                @empty
                <img src="/images/placeholder.svg" alt="" class="w-full h-full object-contain">
                @endforelse
                @if($listing->status !== 'active')<span class="badge {{ $listing->status==='sold' ? 'badge-danger' : 'badge-warning' }}" style="position:absolute;top:.75rem;left:.75rem">{{ $statusLabels[$listing->status] }}</span>@endif
            </div>
            @if($listing->images->count() > 1)
            <div class="flex gap-2 mt-2 overflow-x-auto">
                @foreach($listing->images as $k=>$img)
                <button x-on:click="i={{ $k }}" class="w-16 h-16 flex-shrink-0 rounded overflow-hidden relative" :class="i==={{ $k }}?'ring-primary ring-2':''"><img src="{{ $img->thumbnail_url ?: '/images/placeholder.svg' }}" class="w-full h-full object-cover">@if($img->isVideo())<span class="absolute inset-0 flex items-center justify-center text-white" style="text-shadow:0 1px 3px #000"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>@endif</button>
                @endforeach
            </div>
            @endif
        </div>
        <div class="md:col-span-2 space-y-4">
            <div class="card card-body space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <h1 class="text-2xl font-bold">{{ $listing->title }}</h1>
                    @unless($mine)<button class="btn btn-ghost btn-sm" title="{{ __('Signaler') }}" x-on:click="window.reportContent('App\\Models\\MarketplaceListing', {{ $listing->id }})"><x-icon name="flag" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>@endunless
                </div>
                <div class="text-2xl font-black text-primary">{{ $fmt($listing->price) }} {{ $listing->currency ?? 'XOF' }}
                    @if($listing->price_negotiable)<span class="badge badge-success align-middle">{{ __('Négociable') }}</span>@endif</div>
                <div class="text-sm text-muted">
                    {{ $conditions[$listing->condition] ?? '' }} @if($listing->location_name) · {{ $listing->location_name }} @endif · publié {{ $listing->created_at->diffForHumans() }} · {{ $listing->views_count }} vues · {{ $listing->saves_count }} ★
                </div>
                @if($listing->group)<div class="text-xs"><span class="badge badge-muted">Groupe : {{ $listing->group->name }}</span></div>@endif
                @if($listing->description)<p class="text-sm whitespace-pre-line pt-2">{{ $listing->description }}</p>@endif
            </div>

            <div class="card card-body flex items-center gap-3">
                <img src="{{ $listing->seller->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-md">
                <div class="flex-1"><a href="{{ route('profile.show', $listing->seller->username) }}" class="font-semibold">{{ $listing->seller->full_name }}</a>
                    <div class="text-xs text-muted">Membre depuis {{ $listing->seller->created_at->translatedFormat('F Y') }}</div></div>
            </div>

            @if($mine && $openOrder)
            <a href="{{ route('marketplace.orders', ['tab'=>'sales']) }}" class="card card-body flex items-center gap-3" style="border-color:var(--c-primary)">
                <span class="text-2xl"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
                <span class="flex-1"><b>{{ __('Vente sécurisée en cours') }}</b><br><span class="text-sm text-muted">{{ $openOrder->label() }} · {{ $fmt($openOrder->seller_amount) }} XOF pour vous</span></span>
                <span class="text-primary font-semibold">{{ __('Gérer →') }}</span>
            </a>
            @endif
            {{-- Envoyer l'annonce vers l'extérieur : le lien partagé affiche la photo
                 du produit et un message commercial chez le destinataire. --}}
            @if($listing->group_id === null && in_array($listing->status, ['active','reserved','sold'], true))
            @php $vientDEtrePubliee = $mine && request()->boolean('publiee'); @endphp
            <div class="card card-body space-y-2 @if($vientDEtrePubliee) ring-primary @endif"
                 @if($vientDEtrePubliee) style="box-shadow:0 0 0 2px var(--c-primary)" @endif>
                @if($vientDEtrePubliee)
                    <p class="font-semibold"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Votre annonce est en ligne. Faites-la connaître !') }}</p>
                    <p class="text-xs text-muted">{{ __('Un message avec la photo du produit et le prix part vers vos contacts.') }}</p>
                @else
                    <p class="font-semibold">{{ __('Faire connaître cette annonce') }}</p>
                    <p class="text-xs text-muted">{{ __('La photo du produit et le prix s\'affichent chez vos contacts.') }}</p>
                @endif
                <x-share-menu :subject="$listing" variant="row" />
            </div>
            @endif

            @if($mine)
            <div class="card card-body space-y-3">
                <p class="font-semibold">Votre annonce · {{ $statusLabels[$listing->status] }}@if($listing->status==='sold' && $listing->buyer) · vendu à {{ $listing->buyer->full_name }}@endif</p>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('marketplace.edit', $listing) }}" class="btn btn-ghost flex-1">{{ __('Modifier') }}</a>
                    @if($listing->status !== 'active')<button class="btn btn-ghost flex-1" x-on:click="setStatus('active')">{{ __('Remettre en ligne') }}</button>@endif
                    @if($listing->status === 'active')<button class="btn btn-ghost flex-1" x-on:click="setStatus('reserved')">{{ __('Réserver') }}</button>@endif
                    @if($listing->status !== 'sold')<button class="btn btn-primary flex-1" x-on:click="setStatus('sold')">{{ __('Marquer vendu') }}</button>@endif
                    @if($listing->status !== 'archived')<button class="btn btn-ghost flex-1" x-on:click="setStatus('archived')">{{ __('Archiver') }}</button>@endif
                    <button class="btn btn-danger flex-1" x-on:click="remove()">{{ __('Supprimer') }}</button>
                </div>
                @if($listing->status === 'active')
                @php($boostEnCours = $listing->runningBoost())
                @if($boostEnCours)
                <p class="text-sm" style="color:var(--c-primary)"><x-icon name="rocket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Annonce boostée jusqu'à {{ $boostEnCours->ends_at->translatedFormat('d/m H:i') }} : elle remonte sur Marketplace et paraît dans le fil d'actualité. <a href="{{ route('ads.boosts') }}" class="underline">{{ __('Voir mes boosts') }}</a></p>
                @endif
                {{-- Booster, et recharger pendant la diffusion : le temps et le budget s'ajoutent à ce qui reste --}}
                <button type="button" class="btn btn-primary w-full boost-open" data-min="{{ config('monetization.ads.boost_min_budget') }}" data-cpm="{{ config('monetization.ads.cpm') }}" data-phone="{{ auth()->user()->phone }}" onclick="openBoost({{ $listing->id }}, '{{ route('marketplace.boost', $listing) }}')"><x-icon name="rocket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $boostEnCours ? 'Recharger le boost de cette annonce' : 'Booster cette annonce' }}</button>
                <p class="text-xs text-muted">@if($boostEnCours)Le temps et le budget ajoutés s'additionnent à ce qui reste.@else Une annonce reste sur Marketplace. Boostée, elle remonte en tête de Marketplace et s'affiche aussi dans le fil d'actualité, à partir de {{ number_format(config('monetization.ads.boost_min_budget'),0,',',' ') }} XOF.@endif</p>
                @endif
                <p class="text-sm text-muted">{{ $offers->count() }} offre(s) reçue(s)</p>
                @foreach($offers as $o)
                <div class="text-sm border-t pt-2" style="border-color:var(--c-border)">
                    <b>{{ $o->buyer->full_name }}</b> · {{ $fmt($o->amount) }} XOF
                    <span class="badge badge-muted">{{ $offerLabels[$o->status] }}</span>
                    @if($o->status==='countered')<span class="text-muted">(contre-offre {{ $fmt($o->counter_amount) }} XOF)</span>@endif
                    @if($o->message)<div class="text-muted">{{ $o->message }}</div>@endif
                    @if($o->status==='pending' && $listing->status==='active')
                    <div class="flex gap-2 mt-1">
                        <button class="btn btn-primary btn-sm" x-on:click="respond({{ $o->id }}, 'accept')">{{ __('Accepter') }}</button>
                        <button class="btn btn-ghost btn-sm" x-on:click="counter({{ $o->id }})">{{ __('Contre-offre') }}</button>
                        <button class="btn btn-ghost btn-sm" x-on:click="respond({{ $o->id }}, 'decline')">{{ __('Refuser') }}</button>
                    </div>
                    @endif
                </div>
                @endforeach
            </div>
            @elseif($listing->status === 'sold')
            <div class="card card-body text-center text-muted">{{ __('Cet article a été vendu.') }}</div>
            @elseif($listing->status === 'archived')
            <div class="card card-body text-center text-muted">{{ __('Cette annonce est archivée (visible par vous seul).') }}</div>
            @else
            <div class="card card-body space-y-3">
                <button class="btn btn-primary w-full" x-on:click="ask = !ask"><x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Écrire au vendeur') }}</button>

                {{-- Questions toutes prêtes : on touche, le message part. Pas de clavier à sortir. --}}
                <div x-show="ask" x-cloak x-collapse class="space-y-2">
                    <p class="text-xs text-muted">{{ __('Touchez une question : elle part tout de suite au vendeur.') }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach($listing->questionsRapides() as $question)
                        <button type="button" class="quick-ask" x-bind:disabled="busy"
                                x-on:click="contact(@js($question))">{{ $question }}</button>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-ghost w-full text-sm" x-bind:disabled="busy"
                            x-on:click="contact(null, true)">{{ __('Écrire mon propre message') }}</button>
                </div>

                <button type="button" class="btn btn-ghost w-full" x-on:click="toggleSave()" x-text="saved ? 'Favori ✓' : trad('Favori')"></button>
            </div>

            @if($secure)
            @if($secure['order'])
            <a href="{{ route('marketplace.orders', ['tab'=>'purchases']) }}" class="card card-body flex items-center gap-3" style="border-color:var(--c-primary)">
                <span class="text-2xl"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
                <span class="flex-1"><b>{{ __('Achat sécurisé en cours') }}</b><br><span class="text-sm text-muted">{{ $secure['order']->label() }}</span></span>
                <span class="text-primary font-semibold">{{ __('Suivre →') }}</span>
            </a>
            @elseif(! $secure['blocked'])
            <div class="card card-body space-y-3" id="secure-pay" x-data="{open:false,pin:'',busy:false,err:''}">
                <div class="flex items-start gap-3">
                    <span class="text-2xl"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
                    <div><p class="font-semibold">{{ __('Payer en sécurité avec Attasa Pay') }}</p>
                    <p class="text-sm text-muted">{{ __('L\'argent est gardé par Attasa. Le vendeur n\'est payé qu\'après votre confirmation de réception ; en cas de problème, vous êtes remboursé.') }}</p></div>
                </div>
                <button type="button" class="btn btn-primary w-full" x-show="!open" x-on:click="open=true">{{ __('Payer') }} {{ $fmt($secure['amount']) }} XOF</button>
                <form x-show="open" x-cloak class="space-y-2" x-on:submit.prevent="busy=true;err='';window.act('/marketplace/{{ $listing->id }}/pay','POST',{pin:pin},{silent:true}).then(d=>location.href=d.url).catch(e=>{err=e.message;busy=false})">
                    <p class="text-sm">{{ __('Utilisable pour cet achat :') }} <b>{{ $fmt($secure['balance']) }} XOF</b>@if($secure['balance'] < $secure['amount']) — <a href="{{ route('wallet.index') }}" class="text-primary">{{ __('recharger mon portefeuille') }}</a>@endif</p>
                    <input type="password" inputmode="numeric" autocomplete="off" x-model="pin" class="input w-full" placeholder="{{ __('Votre code PIN Attasa Pay') }}" required maxlength="12">
                    <p class="text-sm" style="color:#dc2626" x-text="err" x-show="err"></p>
                    <button class="btn btn-primary w-full" :disabled="busy" x-text="busy ? 'Paiement…' : 'Confirmer le paiement de {{ $fmt($secure['amount']) }} XOF'"></button>
                    <p class="text-xs text-muted">{{ __('Pas encore de code PIN ?') }} <a href="{{ route('wallet.index') }}" class="text-primary">{{ __('Définissez-le dans Attasa Pay') }}</a>{{ __('. Vous pouvez aussi convenir d\'un paiement en main propre : il reste possible, sans protection.') }}</p>
                </form>
            </div>
            @endif
            @endif

            @if($myOffer && $myOffer->isOpen())
            <div class="card card-body space-y-2" id="my-offer">
                <p class="font-semibold">Votre offre : {{ $fmt($myOffer->amount) }} XOF <span class="badge badge-muted">{{ $offerLabels[$myOffer->status] }}</span></p>
                @if($myOffer->status === 'countered')
                <p class="text-sm">{{ __('Le vendeur vous propose') }} <b>{{ $fmt($myOffer->counter_amount) }} XOF</b>.</p>
                <div class="flex gap-2">
                    <button class="btn btn-primary flex-1" x-on:click="respond({{ $myOffer->id }}, 'accept')">{{ __('Accepter') }}</button>
                    <button class="btn btn-ghost flex-1" x-on:click="respond({{ $myOffer->id }}, 'decline')">{{ __('Refuser') }}</button>
                </div>
                @else
                <button class="btn btn-ghost" x-on:click="respond({{ $myOffer->id }}, 'withdraw')">{{ __('Retirer mon offre') }}</button>
                @endif
            </div>
            @elseif($myOffer && $myOffer->status === 'accepted' && $listing->status === 'reserved' && $listing->sold_to_id === auth()->id())
            <div class="card card-body"><p class="font-semibold"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Offre acceptée ({{ $fmt($myOffer->amount) }} XOF) — l'article vous est réservé.</p>
                @if($myOffer->conversation_id)<a href="{{ route('messages.show', $myOffer->conversation_id) }}" class="text-primary text-sm">{{ __('Organiser la remise →') }}</a>@endif</div>
            @elseif($listing->status === 'active' && $listing->price_negotiable)
            <form class="card card-body space-y-2" x-on:submit.prevent="offer()">
                <p class="font-semibold">{{ __('Faire une offre') }}</p>
                @if($myOffer && $myOffer->status === 'declined')<p class="text-xs text-muted">{{ __('Votre précédente offre a été refusée.') }}</p>@endif
                <input type="number" min="1" x-model="amount" class="input w-full" placeholder="{{ __('Montant proposé (XOF)') }}" required>
                <textarea x-model="message" class="textarea w-full" rows="2" maxlength="500" placeholder="{{ __('Message au vendeur (optionnel)') }}"></textarea>
                <button class="btn btn-primary w-full">{{ __('Envoyer l\'offre') }}</button>
            </form>
            @elseif($listing->status === 'reserved')
            <div class="card card-body text-center text-muted">{{ __('Cet article est réservé.') }}</div>
            @endif
            @endif
        </div>
    </div>

    @if($more->count())
    <h2 class="text-lg font-bold mt-8 mb-3">Autres annonces de {{ $listing->seller->first_name }}</h2>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        @foreach($more as $s)
        <a href="{{ route('marketplace.show', $s) }}" class="card card-flush overflow-hidden">
            <div class="aspect-1-1 bg-hover"><img src="{{ $s->first_image_url ?? '/images/placeholder.svg' }}" class="w-full h-full object-cover"></div>
            <div class="p-2"><div class="font-bold text-sm">{{ $fmt($s->price) }} XOF</div><div class="text-xs truncate-1">{{ $s->title }}</div></div>
        </a>
        @endforeach
    </div>
    @endif
    @if($similar->count())
    <h2 class="text-lg font-bold mt-8 mb-3">{{ __('Annonces similaires') }}</h2>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        @foreach($similar as $s)
        <a href="{{ route('marketplace.show', $s) }}" class="card card-flush overflow-hidden">
            <div class="aspect-1-1 bg-hover"><img src="{{ $s->first_image_url ?? '/images/placeholder.svg' }}" class="w-full h-full object-cover"></div>
            <div class="p-2"><div class="font-bold text-sm">{{ $fmt($s->price) }} XOF</div><div class="text-xs truncate-1">{{ $s->title }}</div></div>
        </a>
        @endforeach
    </div>
    @endif
</div>
@push('scripts')
<script>
function listingPage(id, saved, price){
    return {saved, amount:'', message:'', ask:false, busy:false,
        async offer(){ await window.act(`/marketplace/${id}/offer`,'POST',{amount:this.amount,message:this.message||null}); window.toast?.('Offre envoyée au vendeur.','success'); location.reload(); },
        async toggleSave(){ await window.act(`/marketplace/${id}/save`, this.saved?'DELETE':'POST'); this.saved=!this.saved; },
        async setStatus(st){ await window.act(`/marketplace/${id}/status`,'POST',{status:st}); location.reload(); },
        async remove(){ if(!window.confirm('Supprimer cette annonce ?')) return; await window.act(`/marketplace/${id}`,'DELETE'); location.href='/marketplace/selling'; },
        async contact(question, ouvrirSeulement){
            if(this.busy) return; this.busy = true;
            const corps = ouvrirSeulement ? {ouvrir_seulement:true} : (question ? {message:question} : {});
            try{ const d = await window.act(`/marketplace/${id}/contact`,'POST', corps); location.href = d.url; }
            finally{ this.busy = false; }
        },
        async respond(offerId, action){
            if(action==='decline' && !window.confirm('Refuser cette offre ?')) return;
            await window.act(`/marketplace-offers/${offerId}`,'POST',{action}); location.reload();
        },
        async counter(offerId){
            const v = window.prompt('Montant de votre contre-offre (XOF) :', price); if(!v) return;
            await window.act(`/marketplace-offers/${offerId}`,'POST',{action:'counter',counter_amount:Number(v)}); location.reload();
        },
    };
}
</script>
@endpush
@endsection
