@extends('layouts.app')
@section('title','Mes recours')
@section('content')
@php
    $types = \App\Models\Appeal::TYPES; $statuses = \App\Models\Appeal::STATUSES;
    $actionLabels = ['remove' => __('Contenu retiré'), 'suspend' => __('Compte suspendu'), 'warn' => __('Avertissement')];
@endphp
<div class="max-w-2xl mx-auto px-4 py-6" x-data="appealForm({{ $selectedReport ?? 'null' }})">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="scale" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Recours') }}</h1>

    @if($warnings->count())
    <div class="card card-body mb-4">
        <h3 class="font-bold mb-2">{{ __('Avertissements reçus') }}</h3>
        <ul class="text-sm space-y-1">@foreach($warnings as $w)<li>{{ $w->created_at->format('d/m/Y') }} — {{ $w->reason }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="card card-body mb-6">
        <h3 class="font-bold mb-2">{{ __('Contester une décision') }}</h3>
        <p class="text-sm text-muted mb-4">{{ __('Si vous estimez qu\'une décision de modération est injuste, vous pouvez la contester dans les') }} {{ config('moderation.appeal_window_days') }} {{ __('jours.') }}</p>
        @if($contestable->isEmpty() && $warnings->isEmpty())
            <p class="text-sm text-muted">{{ __('Aucune décision à contester pour le moment.') }}</p>
        @else
        <form class="space-y-3" x-on:submit.prevent="submit()">
            <select x-model="report" class="input-field w-full">
                <option value="">{{ __('Autre décision (avertissement)') }}</option>
                @foreach($contestable as $r)<option value="{{ $r->id }}">{{ $actionLabels[$r->action_taken] ?? $r->action_taken }} — {{ class_basename($r->reportable_type) }} #{{ $r->reportable_id }} ({{ $r->reviewed_at?->format('d/m/Y') }})</option>@endforeach
            </select>
            <textarea x-model="reason" class="textarea-field w-full" rows="4" minlength="10" placeholder="{{ __('Expliquez pourquoi vous contestez cette décision…') }}" required></textarea>
            <textarea x-model="evidence" class="textarea-field w-full" rows="2" placeholder="{{ __('Éléments complémentaires (optionnel)') }}"></textarea>
            <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
            <button type="submit" class="btn-primary">{{ __('Soumettre le recours') }}</button>
        </form>
        @endif
    </div>

    <div class="space-y-3">
        @forelse($appeals as $appeal)
        <div class="card card-body">
            <div class="flex items-start justify-between">
                <div>
                    <p class="font-semibold text-sm">{{ $types[$appeal->type] ?? $appeal->type }}</p>
                    <p class="text-sm text-muted mt-1">{{ $appeal->reason }}</p>
                    @if($appeal->admin_response)<p class="text-sm mt-2"><b>{{ __('Réponse :') }}</b> {{ $appeal->admin_response }}</p>@endif
                    <p class="text-xs text-muted mt-1">{{ $appeal->created_at->diffForHumans() }}</p>
                </div>
                <span class="px-2 py-1 text-xs rounded-full {{ ['pending'=>'bg-yellow-100 text-yellow-800','accepted'=>'bg-green-100 text-green-800','rejected'=>'bg-red-100 text-red-800'][$appeal->status] }}">{{ $statuses[$appeal->status] }}</span>
            </div>
        </div>
        @empty
        <div class="card text-center py-8 text-muted">{{ __('Aucun recours soumis.') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $appeals->links() }}</div>
</div>
@push('scripts')
<script>
function appealForm(selected){
    return {report: selected ? String(selected) : '', reason:'', evidence:'', err:'',
        async submit(){
            this.err='';
            try {
                await window.act('/appeals','POST',{type: this.report ? 'content_removal' : 'account_restriction', report_id: this.report ? Number(this.report) : null, reason:this.reason, evidence:this.evidence||null},{silent:true});
                location.reload();
            } catch(e){ this.err = e.message; }
        }};
}
</script>
@endpush
@endsection
