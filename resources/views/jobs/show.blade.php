{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title', $job->title.' – Emplois')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <a href="{{ route('jobs.index') }}" class="text-sm text-primary">{{ __('← Emplois') }}</a>
    @if(!$isOpen)<div class="alert alert-warning mt-3">{{ __('Cette offre est fermée aux candidatures.') }}</div>@endif

    <div class="card card-body mt-3 space-y-2">
        <div class="flex items-start justify-between gap-2">
            <h1 class="text-2xl font-bold">{{ $job->title }}</h1>
            @unless($manage)<button class="btn btn-ghost btn-sm" title="{{ __('Signaler') }}" onclick="window.reportContent('App\\Models\\Job', {{ $job->id }})"><x-icon name="flag" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>@endunless
        </div>
        <div class="flex items-center gap-2">
            <img src="{{ $job->page?->avatar_url ?? '/images/default-group.svg' }}" class="w-8 h-8 rounded object-cover">
            @if($job->page)<a href="{{ route('pages.show', $job->page) }}" class="text-sm">{{ $job->page->name }}</a>@endif
        </div>
        <div class="flex flex-wrap gap-2 text-xs">
            <span class="badge badge-muted">{{ $types[$job->type] ?? $job->type }}</span>
            @if($job->is_remote)<span class="badge badge-success">{{ __('Télétravail') }}</span>@endif
            @if($job->location)<span class="badge badge-muted">{{ $job->location }}</span>@endif
            @if($job->salary_min)<span class="badge badge-primary">
                {{ number_format($job->salary_min, 0, ',', ' ') }}@if($job->salary_max)–{{ number_format($job->salary_max, 0, ',', ' ') }}@endif
                {{ $job->salary_currency }}/{{ $periods[$job->salary_period] ?? $job->salary_period }}</span>@endif
        </div>
        <div class="text-xs text-muted">
            Publiée {{ $job->created_at->diffForHumans() }} · {{ $job->applications_count }} candidature(s)
            @if($job->expires_at) · expire le {{ $job->expires_at->format('d/m/Y') }}@endif
        </div>
    </div>

    <div class="card card-body mt-4">
        <h2 class="font-bold mb-2">{{ __('Description du poste') }}</h2>
        <p class="text-sm whitespace-pre-line">{{ $job->description }}</p>

        @if(is_array($job->requirements) && count($job->requirements))
        <h2 class="font-bold mt-4 mb-2">{{ __('Profil recherché') }}</h2>
        <ul class="text-sm list-disc pl-5">@foreach($job->requirements as $r)<li>{{ $r }}</li>@endforeach</ul>
        @endif

        @if(is_array($job->benefits) && count($job->benefits))
        <h2 class="font-bold mt-4 mb-2">{{ __('Avantages') }}</h2>
        <ul class="text-sm list-disc pl-5">@foreach($job->benefits as $b)<li>{{ $b }}</li>@endforeach</ul>
        @endif
    </div>

    @if($manage)
        <div class="card card-body mt-4 space-y-2" id="manage-job">
            <p class="text-sm text-muted">{{ __('Vous gérez cette offre. Candidatures :') }} <a href="{{ route('jobs.recruiter', ['job'=>$job->id]) }}" class="text-primary">{{ $job->applications_count }} à consulter</a>.</p>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('jobs.edit', $job) }}" class="btn btn-ghost btn-sm">{{ __('Modifier') }}</a>
                @if($job->is_active)
                <button class="btn btn-ghost btn-sm" onclick="if(confirm('Fermer cette offre ?')) window.act('{{ route('jobs.close', $job) }}').then(()=>location.reload())">{{ __('Fermer') }}</button>
                @else
                <button class="btn btn-ghost btn-sm" onclick="window.act('{{ route('jobs.reopen', $job) }}').then(()=>location.reload()).catch(()=>{const d=prompt('Nouvelle date d\'expiration (AAAA-MM-JJ) :'); if(d) window.act('{{ route('jobs.reopen', $job) }}','POST',{expires_at:d}).then(()=>location.reload())})">{{ __('Rouvrir') }}</button>
                @endif
                <button class="btn btn-danger btn-sm" onclick="if(confirm('Supprimer définitivement cette offre ?')) window.act('{{ route('jobs.destroy', $job) }}','DELETE').then(()=>location.href='{{ route('jobs.recruiter') }}')">{{ __('Supprimer') }}</button>
            </div>
        </div>
    @elseif($application)
        <div class="card card-body mt-4 space-y-2" id="my-application">
            <p class="font-semibold"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Votre candidature a été envoyée — statut : {{ $statuts[$application->status] ?? $application->status }}</p>
            <div class="flex gap-3 text-sm">
                <a href="{{ route('jobs.applications') }}" class="text-primary">{{ __('Suivre mes candidatures') }}</a>
                @if($application->status !== 'hired')
                <button class="text-primary" onclick="if(confirm('Retirer votre candidature ?')) window.act('{{ route('jobs.applications.withdraw', $application) }}','DELETE').then(()=>location.reload())">{{ __('Retirer ma candidature') }}</button>
                @endif
            </div>
        </div>
    @elseif($isOpen)
        <form class="card card-body mt-4 space-y-3" enctype="multipart/form-data" x-data="{err:''}" x-on:submit.prevent="
            fetch('{{ route('jobs.apply', $job) }}',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'},body:new FormData($el)})
            .then(r=>r.json().then(d=>{ if(!r.ok) throw new Error((d.errors?Object.values(d.errors).flat()[0]:null)||d.message||'Erreur'); location.reload(); }))
            .catch(e=>err=e.message)">
            <h2 class="font-bold">{{ __('Postuler') }}</h2>
            <div><label class="input-label">{{ __('Lettre de motivation') }}</label>
                <textarea name="cover_letter" rows="6" maxlength="3000" class="textarea w-full"
                          placeholder="{{ __('Présentez-vous en quelques lignes…') }}"></textarea></div>
            <div><label class="input-label">{{ __('CV (PDF ou Word, 5 Mo max)') }}</label>
                <input type="file" name="cv" accept=".pdf,.doc,.docx" class="input w-full"></div>
            <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
            <button class="btn btn-primary w-full">{{ __('Envoyer ma candidature') }}</button>
        </form>
    @endif
</div>
@endsection
