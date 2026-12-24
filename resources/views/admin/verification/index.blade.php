@extends('layouts.app')
@section('title','Demandes de vérification')
@section('content')
@php
    $raisons = ['Pièce d\'identité illisible ou incomplète', __('Le nom de la pièce ne correspond pas au profil'), __('Notoriété insuffisante pour le moment'), __('Justificatifs insuffisants'), __('Profil incomplet ou récent'), __('Contenu ne respectant pas les règles de la communauté')];
@endphp
<div class="max-w-5xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-1"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Demandes de vérification') }}</h1>
    <p class="text-xs text-muted mb-4">{{ __('Les pièces d\'identité sont supprimées dès la décision. Chaque consultation d\'une pièce est inscrite au journal d\'audit.') }}</p>
    @if(session('success'))<div class="mb-4 p-3 rounded-xl bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif
    <form method="GET" class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        @foreach(['pending'=>'En attente','approved'=>'Accordées','rejected'=>'Refusées','all'=>'Toutes'] as $k=>$l)
        <a href="{{ route('admin.verification.index', array_filter(['status' => $k, 'q' => request('q')])) }}" class="px-3 py-1 rounded-full {{ $status===$k?'bg-primary text-white':'bg-surface' }}">{{ $l }}@if($k !== 'all') <b>({{ $counts[$k] ?? 0 }})</b>@endif</a>
        @endforeach
        <input type="hidden" name="status" value="{{ $status }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Rechercher un membre') }}" class="input-field w-52 ml-auto">
        <button class="btn-ghost">{{ __('Chercher') }}</button>
    </form>
    <div class="space-y-3">
    @forelse($requests as $r)
        @php $v = $r->verifiable; $isUser = $r->verifiable_type === \App\Models\User::class; $m = $meta[$r->verifiable_id] ?? null; @endphp
        <div class="card card-body" data-verification="{{ $r->id }}">
            <div class="flex flex-wrap items-start gap-3">
                <img src="{{ $v?->avatar_url ?? asset('images/default-avatar.svg') }}" class="avatar avatar-md" alt="">
                <div class="flex-1 min-w-[16rem]">
                    <p class="font-semibold flex flex-wrap items-center gap-2">
                        @if($isUser && $v)<a class="underline" href="{{ route('profile.show', $v->username) }}" target="_blank" rel="noopener">{{ $v->full_name }}</a> <span class="text-xs text-muted">{{ '@'.$v->username }}</span>
                        @else{{ $v?->full_name ?? $v?->name ?? '—' }}@endif
                        <span class="badge badge-muted">{{ \App\Models\VerificationRequest::CATEGORIES[$r->category] ?? $r->category }}</span>
                        @if($v?->is_verified && $r->status === 'pending')<span class="badge badge-success">{{ __('déjà vérifié') }}</span>@endif
                        @if($v?->is_banned)<span class="badge badge-danger">{{ __('compte suspendu') }}</span>@endif
                    </p>
                    @if($isUser && $v && $m)
                    <p class="text-xs text-muted mt-1">
                        Inscrit {{ $v->created_at->diffForHumans() }} · {{ number_format($m['followers'],0,',',' ') }} abonné(s) · {{ number_format($m['posts'],0,',',' ') }} publication(s)
                        · e-mail {{ $v->email_verified_at ? 'confirmé' : 'non confirmé' }}
                        @if($m['warnings'])· <span style="color:#b45309">{{ $m['warnings'] }} {{ __('avertissement(s)') }}</span>@endif
                        @if($m['refused'] && $r->status === 'pending')· <span style="color:#b45309">{{ $m['refused'] }} {{ __('refus précédent(s)') }}</span>@endif
                    </p>
                    @endif
                    <p class="text-sm mt-2 whitespace-pre-line">{{ $r->reason }}</p>
                    <p class="text-xs text-muted mt-1">Reçue {{ $r->created_at->diffForHumans() }} ({{ $r->created_at->format('d/m/Y H:i') }})
                        @if($r->status!=='pending') · <b>{{ $r->status==='approved'?'Accordée':'Refusée' }}</b> par {{ $r->reviewedBy?->full_name ?? '—' }} {{ $r->reviewed_at?->format('d/m/Y') }}{{ $r->admin_note ? ' — « '.$r->admin_note.' »' : '' }}@endif</p>
                    @if($r->status==='pending')
                    <div class="flex flex-wrap gap-2 mt-2 text-sm">
                        <a class="btn-ghost text-xs" target="_blank" rel="noopener" href="{{ route('admin.verification.document', [$r, 'id']) }}"><x-icon name="file" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Pièce d\'identité') }}</a>
                        @foreach($r->documents['proof'] ?? [] as $i=>$p)
                        <a class="btn-ghost text-xs" target="_blank" rel="noopener" href="{{ route('admin.verification.document', [$r, 'proof', $i]) }}"><x-icon name="paperclip" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Justificatif') }} {{ $i+1 }}</a>
                        @endforeach
                    </div>
                    @endif
                </div>
                @if($r->status==='pending')
                <div class="flex flex-col gap-2 w-full sm:w-64">
                    <form method="POST" action="{{ route('admin.verification.approve', $r) }}" class="flex flex-col gap-1" onsubmit="return confirm('Accorder le badge vérifié à ce compte ? Les pièces seront supprimées.')">@csrf
                        <input name="note" maxlength="500" class="input-field text-xs" placeholder="{{ __('Note interne (facultatif)') }}">
                        <button class="btn-primary text-xs px-3 py-1.5 w-full">{{ __('Accorder le badge') }}</button></form>
                    <form method="POST" action="{{ route('admin.verification.reject', $r) }}" class="flex flex-col gap-1" onsubmit="return confirm('Refuser cette demande ? Le motif sera communiqué au membre et les pièces supprimées.')">@csrf
                        <input name="note" maxlength="500" list="raisons-refus" class="input-field text-xs" placeholder="{{ __('Motif du refus (communiqué au membre)') }}" required>
                        <button class="btn-ghost text-xs px-3 py-1.5 w-full" style="color:#dc2626">{{ __('Refuser') }}</button></form>
                </div>
                @endif
            </div>
        </div>
    @empty
        <div class="card text-center py-10 text-muted">{{ __('Aucune demande') }}{{ $status === 'pending' ? ' en attente' : '' }}.</div>
    @endforelse
    </div>
    <datalist id="raisons-refus">@foreach($raisons as $x)<option value="{{ $x }}">@endforeach</datalist>
    <div class="mt-4">{{ $requests->links() }}</div>
</div>
@endsection
