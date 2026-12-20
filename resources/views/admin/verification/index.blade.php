@extends('layouts.app')
@section('title','Demandes de vérification')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-4"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Demandes de vérification</h1>
    @if(session('success'))<div class="mb-4 p-3 rounded-xl bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif
    <div class="flex gap-2 mb-4 text-sm">
        @foreach(['pending'=>'En attente','approved'=>'Accordées','rejected'=>'Refusées','all'=>'Toutes'] as $k=>$l)
        <a href="?status={{ $k }}" class="px-3 py-1 rounded-full {{ $status===$k?'bg-primary text-white':'bg-surface' }}">{{ $l }}</a>
        @endforeach
    </div>
    <div class="space-y-3">
    @forelse($requests as $r)
        <div class="card card-body">
            <div class="flex items-start gap-3">
                <img src="{{ $r->verifiable?->avatar_url ?? asset('images/default-avatar.svg') }}" class="avatar avatar-md">
                <div class="flex-1 min-w-0">
                    <p class="font-semibold">{{ $r->verifiable?->full_name ?? $r->verifiable?->name ?? '—' }} <span class="text-xs text-muted">· {{ \App\Models\VerificationRequest::CATEGORIES[$r->category] ?? $r->category }}</span></p>
                    <p class="text-sm mt-1 whitespace-pre-line">{{ $r->reason }}</p>
                    <p class="text-xs text-muted mt-1">Reçue {{ $r->created_at->diffForHumans() }}
                        @if($r->status!=='pending') · {{ $r->status==='approved'?'Accordée':'Refusée' }} par {{ $r->reviewedBy?->full_name }}{{ $r->admin_note ? ' — '.$r->admin_note : '' }}@endif</p>
                    @if($r->status==='pending')
                    <div class="flex flex-wrap gap-2 mt-2 text-sm">
                        <a class="underline" target="_blank" href="{{ route('admin.verification.document', [$r, 'id']) }}"><x-icon name="file" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Pièce d'identité</a>
                        @foreach($r->documents['proof'] ?? [] as $i=>$p)
                        <a class="underline" target="_blank" href="{{ route('admin.verification.document', [$r, 'proof', $i]) }}"><x-icon name="paperclip" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Justificatif {{ $i+1 }}</a>
                        @endforeach
                    </div>
                    @endif
                </div>
                @if($r->status==='pending')
                <div class="flex flex-col gap-2">
                    <form method="POST" action="{{ route('admin.verification.approve', $r) }}">@csrf<button class="btn-primary text-xs px-3 py-1.5 w-full">✓ Accorder</button></form>
                    <form method="POST" action="{{ route('admin.verification.reject', $r) }}" class="flex gap-1">@csrf
                        <input name="note" class="input-field text-xs" placeholder="Motif du refus" required><button class="btn-ghost text-xs px-2">✕</button></form>
                </div>
                @endif
            </div>
        </div>
    @empty
        <div class="card text-center py-10 text-muted">Aucune demande.</div>
    @endforelse
    </div>
    <div class="mt-4">{{ $requests->links() }}</div>
</div>
@endsection
