@extends('layouts.app')
@section('title','Recours')
@section('content')
@php $types = \App\Models\Appeal::TYPES; $statuses = \App\Models\Appeal::STATUSES; @endphp
<div class="max-w-5xl mx-auto px-4 py-6" x-data="appeals()">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="scale" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Recours') }}</h1>
    <div class="flex gap-2 mb-4">
        @foreach($statuses as $k=>$l)<a href="{{ route('admin.appeals.index', ['status'=>$k]) }}" class="badge {{ $status===$k ? 'badge-primary' : 'badge-muted' }}">{{ __($l) }}</a>@endforeach
    </div>
    <div class="space-y-3">
        @forelse($appeals as $a)
        <div class="card card-body" data-appeal="{{ $a->id }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-sm">{{ $a->user->full_name }} · {{ $types[$a->type] ?? $a->type }}
                        @if($a->user->is_banned)<span class="badge" style="background:#ef4444">{{ __('suspendu') }}</span>@endif</p>
                    @if($a->type==='ban' && $a->user->ban_reason)<p class="text-xs text-muted">Motif de la suspension : {{ $a->user->ban_reason }}</p>@endif
                    @if($a->report)@php $d = $service->describe($a->report); @endphp
                    <p class="text-xs text-muted">Décision contestée : {{ $d['label'] }} #{{ $a->report->reportable_id }} ({{ $a->report->action_taken }}, motif {{ $a->report->reason }})@if($d['excerpt']) — « {{ $d['excerpt'] }} »@endif</p>@endif
                    <p class="text-sm mt-2 whitespace-pre-line">{{ $a->reason }}</p>
                    @if($a->evidence)<p class="text-xs text-muted mt-1">Éléments : {{ $a->evidence }}</p>@endif
                    <p class="text-xs text-muted mt-1">{{ $a->created_at->diffForHumans() }}</p>
                    @if($a->status!=='pending')<p class="text-xs mt-1"><b>{{ $statuses[$a->status] }}</b> par {{ $a->reviewer?->full_name }} — {{ $a->admin_response }}</p>@endif
                </div>
                @if($a->status==='pending')
                <div class="flex gap-2">
                    <button class="btn btn-primary btn-sm" x-on:click="decide({{ $a->id }}, 'accept')" data-action="accept">{{ __('Accepter') }}</button>
                    <button class="btn btn-ghost btn-sm" x-on:click="decide({{ $a->id }}, 'reject')" data-action="reject">{{ __('Refuser') }}</button>
                </div>
                @endif
            </div>
        </div>
        @empty
        <div class="card text-center py-10 text-muted">{{ __('Aucun recours.') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $appeals->links() }}</div>
</div>
@push('scripts')
<script>
function appeals(){
    return { async decide(id, decision){
        const response = prompt(decision==='accept' ? 'Message au membre (optionnel) :' : 'Motif du refus (obligatoire) :', '');
        if (response === null) return;
        await window.act(`/admin/appeals/${id}/decide`, 'POST', {decision, response: response || null});
        location.reload();
    }};
}
</script>
@endpush
@endsection
