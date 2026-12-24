{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Espace recruteur')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6" x-data="{onglet:'{{ ($filterJob || $filterStatus) ? 'candidats' : 'offres' }}'}">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold">{{ __('Espace recruteur') }}</h1>
        @if($pages->count())
        <a href="{{ route('jobs.create') }}" class="btn btn-primary">{{ __('+ Publier une offre') }}</a>
        @endif
    </div>

    @if(!$pages->count())
    <div class="alert alert-info mb-5">
        {{ __('Une offre d\'emploi est publiée au nom d\'une page.') }}
        <a href="{{ route('pages.create') }}" class="text-primary">{{ __('Créez d\'abord une page') }}</a>.
    </div>
    @endif

    <div class="tabs mb-5">
        <button class="tab" :class="onglet==='offres' ? 'tab-item active' : 'tab-item'" @click="onglet='offres'">{{ __('Mes offres') }}</button>
        <button class="tab" :class="onglet==='candidats' ? 'tab-item active' : 'tab-item'" @click="onglet='candidats'">{{ __('Candidatures reçues') }}</button>
    </div>

    {{-- Offres publiées --}}
    <div x-show="onglet==='offres'" class="card card-flush">
        @forelse($jobs as $job)
        <div class="flex flex-wrap items-center gap-3 p-4" style="border-bottom:1px solid var(--c-border)">
            <div class="flex-1 min-w-0">
                <a href="{{ route('jobs.show', $job) }}" class="font-semibold">{{ $job->title }}</a>
                <div class="text-sm text-muted">{{ $job->page?->name }} · {{ $types[$job->type] ?? $job->type }}
                    · {{ $job->applications_count }} candidature(s)</div>
            </div>
            <span class="badge {{ $job->isOpen() ? 'badge-success' : 'badge-muted' }}">{{ $job->isOpen() ? 'En ligne' : ($job->is_active ? 'Expirée' : 'Fermée') }}</span>
            <a href="{{ route('jobs.recruiter', ['job'=>$job->id]) }}" class="btn btn-ghost btn-sm">{{ __('Candidatures') }}</a>
            <a href="{{ route('jobs.edit', $job) }}" class="btn btn-ghost btn-sm">{{ __('Modifier') }}</a>
            @if($job->is_active)
            <button class="btn btn-ghost btn-sm" onclick="if(window.confirm('Fermer cette offre ?')) window.act('{{ route('jobs.close', $job) }}').then(()=>location.reload())">{{ __('Fermer') }}</button>
            @else
            <button class="btn btn-ghost btn-sm" onclick="window.act('{{ route('jobs.reopen', $job) }}').then(()=>location.reload()).catch(()=>{const d=prompt('Nouvelle date d\'expiration (AAAA-MM-JJ) :'); if(d) window.act('{{ route('jobs.reopen', $job) }}','POST',{expires_at:d}).then(()=>location.reload())})">{{ __('Rouvrir') }}</button>
            @endif
        </div>
        @empty
        <div class="p-12 text-center text-muted">{{ __('Vous n\'avez publié aucune offre.') }}</div>
        @endforelse
    </div>
    <div x-show="onglet==='offres'" class="mt-4">{{ $jobs->links() }}</div>

    {{-- Candidatures reçues --}}
    <div x-show="onglet==='candidats'" x-cloak>
        <form method="GET" class="flex flex-wrap gap-2 mb-3">
            <select name="job" class="select" style="width:16rem"><option value="">{{ __('Toutes les offres') }}</option>
                @foreach($jobs as $j)<option value="{{ $j->id }}" @selected((string)$filterJob === (string)$j->id)>{{ $j->title }}</option>@endforeach</select>
            <select name="status" class="select" style="width:12rem"><option value="">{{ __('Tous les statuts') }}</option>
                @foreach($statuts as $k=>$l)<option value="{{ $k }}" @selected($filterStatus === $k)>{{ __($l) }}</option>@endforeach</select>
            <button class="btn btn-ghost">{{ __('Filtrer') }}</button>
        </form>
        <div class="card card-flush">
        @forelse($applications as $a)
        <div class="p-4" style="border-bottom:1px solid var(--c-border)" x-data="{open:false, note:@js($a->recruiter_note ?? ''), saved:false}">
            <div class="flex flex-wrap items-center gap-3">
                <img src="{{ $a->applicant?->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-sm">
                <div class="flex-1 min-w-0">
                    <a href="{{ $a->applicant ? route('profile.show', $a->applicant->username) : '#' }}" class="font-semibold">{{ $a->applicant?->full_name }}</a>
                    <div class="text-sm text-muted truncate-1">{{ $a->job->title }} · {{ $a->created_at->diffForHumans() }}</div>
                </div>
                @if($a->cv_url)<a href="{{ $a->cv_url }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">{{ __('CV') }}</a>@endif
                <button class="btn btn-ghost btn-sm" x-on:click="open=!open; if(open && '{{ $a->status }}'==='applied') window.act('/job-applications/{{ $a->id }}','PUT',{status:'viewed'},{silent:true})">{{ __('Détails') }}</button>
                <select class="select" style="width:11rem" data-app="{{ $a->id }}"
                        x-on:change="window.act('/job-applications/{{ $a->id }}','PUT',{status:$el.value}).then(()=>window.toast?.('Statut mis à jour','success'))">
                    @foreach($statuts as $k=>$l)<option value="{{ $k }}" @selected($a->status===$k)>{{ __($l) }}</option>@endforeach
                </select>
            </div>
            <div x-show="open" x-cloak class="mt-3 space-y-2 text-sm">
                <div class="whitespace-pre-line">{{ $a->cover_letter ?: 'Aucune lettre de motivation.' }}</div>
                <textarea x-model="note" rows="2" maxlength="2000" class="textarea w-full" placeholder="{{ __('Note interne (visible par l\'équipe de recrutement seulement)') }}"></textarea>
                <button class="btn btn-ghost btn-sm" x-on:click="window.act('/job-applications/{{ $a->id }}','PUT',{recruiter_note:note}).then(()=>{saved=true; setTimeout(()=>saved=false,2000)})">{{ __('Enregistrer la note') }}</button>
                <span x-show="saved" class="text-xs text-muted">{{ __('Enregistré') }}</span>
            </div>
        </div>
        @empty
        <div class="p-12 text-center text-muted">{{ __('Aucune candidature reçue pour l\'instant.') }}</div>
        @endforelse
        </div>
    </div>
</div>
@endsection
