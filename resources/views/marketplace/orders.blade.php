@extends('layouts.app')
@section('title','Mes commandes sécurisées')
@section('content')
@php
    $fmt = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $reasons = ['buyer_confirmed'=>__('Réception confirmée'),'auto_release'=>__('Libéré automatiquement'),'admin_release'=>__('Litige tranché : vendeur payé'),'buyer_cancelled'=>'Annulé par l\'acheteur','seller_cancelled'=>__('Annulé par le vendeur'),'undelivered'=>__('Non remis dans les délais'),'admin_refund'=>__('Litige tranché : acheteur remboursé')];
    $tone = ['paid'=>'badge-warning','delivered'=>'badge-primary','disputed'=>'badge-danger','released'=>'badge-success','refunded'=>'badge-muted'];
@endphp
<div class="max-w-3xl mx-auto px-4 py-6" x-data="orders()">
    <a href="{{ route('marketplace.index') }}" class="text-sm text-primary">{{ __('← Marketplace') }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-1"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Mes commandes sécurisées') }}</h1>
    <p class="text-sm text-muted mb-4">{{ __('L\'argent de l\'acheteur est gardé par Attasa jusqu\'à la remise de l\'article. En cas de problème, un litige bloque les fonds jusqu\'à la décision d\'Attasa.') }}</p>

    <div class="tab-nav mb-4">
        <a href="{{ route('marketplace.orders', ['tab'=>'purchases']) }}" class="tab-item {{ $tab==='purchases' ? 'active' : '' }}">Mes achats @if($held['purchases']>0)<span class="badge badge-warning ml-1">{{ $fmt($held['purchases']) }} {{ __('XOF bloqués') }}</span>@endif</a>
        <a href="{{ route('marketplace.orders', ['tab'=>'sales']) }}" class="tab-item {{ $tab==='sales' ? 'active' : '' }}">Mes ventes @if($held['sales']>0)<span class="badge badge-warning ml-1">{{ $fmt($held['sales']) }} {{ __('XOF à recevoir') }}</span>@endif</a>
    </div>

    <div class="space-y-3">
    @forelse($orders as $o)
        @php $buyer = $tab==='purchases'; $other = $buyer ? $o->seller : $o->buyer; @endphp
        <div class="card card-body space-y-3" data-order="{{ $o->id }}">
            <div class="flex gap-3">
                <img src="{{ $o->listing?->first_image_url ?? '/images/placeholder.svg' }}" alt="" class="w-16 h-16 rounded-lg object-cover flex-shrink-0">
                <div class="min-w-0 flex-1">
                    <span class="badge {{ $tone[$o->status] ?? 'badge-muted' }} mb-1 inline-block">{{ $o->label() }}</span>
                    <a href="{{ route('marketplace.show', $o->listing_id) }}" class="font-semibold truncate-1 block">{{ $o->listing?->title ?? 'Annonce supprimée' }}</a>
                    <p class="text-sm text-muted truncate-1">{{ $buyer ? 'Vendeur' : 'Acheteur' }} : <a href="{{ route('profile.show', $other->username) }}" class="text-primary">{{ $other->full_name }}</a> · <a href="{{ route('messages.index', ['userId' => $other->id]) }}" class="text-primary"><x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Écrire') }}</a></p>
                    <p class="text-sm"><b>{{ $fmt($buyer ? $o->amount : $o->seller_amount) }} XOF</b></p>
                </div>
            </div>

            @unless($buyer)<p class="text-xs text-muted">Prix {{ $fmt($o->amount) }} XOF − commission Attasa {{ $fmt($o->commission) }} XOF = {{ $fmt($o->seller_amount) }} XOF pour vous.</p>@endunless
            <p class="text-xs text-muted">
                Payé {{ $o->paid_at?->diffForHumans() }}
                @if($o->status==='paid' && $o->deliver_by) · sans remise avant le {{ $o->deliver_by->translatedFormat('d/m à H:i') }}, l'acheteur est remboursé automatiquement @endif
                @if($o->status==='delivered' && $o->release_at) · libération automatique le {{ $o->release_at->translatedFormat('d/m à H:i') }} @endif
                @if($o->closed_reason) · {{ $reasons[$o->closed_reason] ?? $o->closed_reason }} @endif
            </p>

            @if($o->status==='disputed')
            <div class="text-sm rounded-lg p-3" style="background:var(--c-hover)">
                <p><b>{{ __('Motif de l\'acheteur :') }}</b> {{ $o->dispute_reason }}</p>
                @if($o->seller_reply)<p class="mt-1"><b>{{ __('Réponse du vendeur :') }}</b> {{ $o->seller_reply }}</p>@endif
                <p class="text-xs text-muted mt-1">{{ __('Les fonds sont bloqués. Attasa examine le dossier et rembourse l\'acheteur ou paie le vendeur.') }}</p>
            </div>
            @endif
            @if($o->admin_note && in_array($o->status, ['released','refunded']) && in_array($o->closed_reason, ['admin_release','admin_refund']))
            <p class="text-sm rounded-lg p-3" style="background:var(--c-hover)"><b>{{ __('Décision d\'Attasa :') }}</b> {{ $o->admin_note }}</p>
            @endif

            <div class="flex flex-wrap gap-2">
            @if($buyer)
                @if(in_array($o->status, ['paid','delivered']))
                <button class="btn btn-primary btn-sm" x-on:click="confirm({{ $o->id }})"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('J\'ai reçu l\'article') }}</button>
                <button class="btn btn-ghost btn-sm" x-on:click="dispute({{ $o->id }})"><x-icon name="alert" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Signaler un problème') }}</button>
                @endif
                @if($o->status==='paid')<button class="btn btn-ghost btn-sm" x-on:click="cancel({{ $o->id }})">{{ __('Annuler et être remboursé') }}</button>@endif
            @else
                @if($o->status==='paid')
                <button class="btn btn-primary btn-sm" x-on:click="deliver({{ $o->id }})"><x-icon name="package" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('J\'ai remis l\'article') }}</button>
                <button class="btn btn-ghost btn-sm" x-on:click="cancel({{ $o->id }})">{{ __('Annuler (rembourser l\'acheteur)') }}</button>
                @elseif($o->status==='delivered')<span class="text-sm text-muted">{{ __('En attente de la confirmation de l\'acheteur.') }}</span>
                @elseif($o->status==='disputed')<button class="btn btn-primary btn-sm" x-on:click="reply({{ $o->id }})">{{ __('Répondre au litige') }}</button>
                @endif
            @endif
            </div>
        </div>
    @empty
        <x-empty icon="🛡️" :title="$tab==='purchases' ? 'Aucun achat sécurisé' : 'Aucune vente sécurisée'"
            :text="$tab==='purchases' ? 'Sur une annonce, choisissez « Payer en sécurité » : votre argent n\'est versé au vendeur qu\'après votre confirmation.' : 'Quand un acheteur paie en sécurité, la commande apparaît ici ; vous êtes payé dès qu\'il confirme la réception.'"
            :href="route('marketplace.index')" :action="__('Parcourir la Marketplace')"/>
    @endforelse
    </div>
    <div class="mt-6">{{ $orders->links() }}</div>
</div>
@push('scripts')
<script>
function orders(){
    const go = async (id, action, body, ask) => { if (ask && !window.confirm(ask)) return; await window.act(`/marketplace-orders/${id}/${action}`, 'POST', body || null); location.reload(); };
    return {
        deliver: id => go(id, 'deliver', null, "Confirmez-vous avoir remis l'article à l'acheteur ?"),
        confirm: id => go(id, 'confirm', null, "Confirmez-vous avoir reçu l'article ? Le vendeur sera payé."),
        cancel: id => go(id, 'cancel', null, "Annuler cette commande ? L'acheteur est remboursé intégralement."),
        dispute(id){ const r = window.prompt("Décrivez le problème (10 caractères minimum). Les fonds seront bloqués jusqu'à la décision d'Attasa :"); if (r) go(id, 'dispute', {reason: r}); },
        reply(id){ const r = window.prompt('Votre réponse au litige :'); if (r) go(id, 'reply', {reply: r}); },
    };
}
</script>
@endpush
@endsection
