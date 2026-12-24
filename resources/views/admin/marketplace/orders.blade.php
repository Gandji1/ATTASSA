@extends('layouts.app')
@section('title','Ventes sécurisées')
@section('content')
@php $fmt = fn ($v) => number_format((float) $v, 0, ',', ' '); $tabs = ['disputed'=>__('Litiges'),'held'=>__('En séquestre'),'closed'=>__('Terminées')]; @endphp
<div class="max-w-5xl mx-auto px-4 py-6" x-data="arbitrage()">
    <h1 class="text-2xl font-bold mb-1"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Ventes sécurisées Marketplace') }}</h1>
    <p class="text-sm text-muted mb-4">{{ __('Argent actuellement gardé en séquestre :') }} <b>{{ $fmt($escrow) }} XOF</b> {{ __('(reversé aux vendeurs ou remboursé aux acheteurs).') }}</p>
    <div class="flex gap-2 mb-4">
        @foreach($tabs as $k=>$l)<a href="{{ route('admin.marketplace-orders.index', ['status'=>$k]) }}" class="badge {{ $filter===$k ? 'badge-primary' : 'badge-muted' }}">{{ __($l) }}</a>@endforeach
    </div>
    <div class="space-y-3">
    @forelse($orders as $o)
        <div class="card card-body space-y-2" data-order="{{ $o->id }}">
            <div class="flex flex-wrap justify-between gap-2">
                <p class="font-semibold">{{ $o->listing?->title ?? 'Annonce supprimée' }} · {{ $fmt($o->amount) }} XOF <span class="badge badge-muted">{{ $o->label() }}</span></p>
                <p class="text-xs text-muted">{{ $o->reference }}</p>
            </div>
            <p class="text-sm">{{ __('Acheteur :') }} <b>{{ $o->buyer->full_name }}</b> {{ __('· Vendeur :') }} <b>{{ $o->seller->full_name }}</b> · commission {{ $fmt($o->commission) }} XOF</p>
            @if($o->dispute_reason)<p class="text-sm"><b>{{ __('Motif de l\'acheteur :') }}</b> {{ $o->dispute_reason }}</p>@endif
            @if($o->seller_reply)<p class="text-sm"><b>{{ __('Réponse du vendeur :') }}</b> {{ $o->seller_reply }}</p>@endif
            @if($o->admin_note)<p class="text-sm text-muted"><b>{{ __('Décision :') }}</b> {{ $o->admin_note }}</p>@endif
            @if($o->status==='disputed')
            <div class="flex gap-2">
                <button class="btn btn-primary btn-sm" x-on:click="decide({{ $o->id }}, 'release')">{{ __('Payer le vendeur') }}</button>
                <button class="btn btn-ghost btn-sm" x-on:click="decide({{ $o->id }}, 'refund')">{{ __('Rembourser l\'acheteur') }}</button>
            </div>
            @endif
        </div>
    @empty
        <x-empty icon="⚖️" :title="__('Rien à traiter ici')" />
    @endforelse
    </div>
    <div class="mt-4">{{ $orders->links() }}</div>
</div>
@push('scripts')
<script>
function arbitrage(){ return { async decide(id, decision){
    const note = prompt(decision==='release' ? 'Motif de la décision (envoyé aux deux parties) :' : 'Motif du remboursement (envoyé aux deux parties) :');
    if (!note) return;
    await window.act(`/admin/marketplace-orders/${id}/resolve`, 'POST', {decision, note}); location.reload();
}};}
</script>
@endpush
@endsection
