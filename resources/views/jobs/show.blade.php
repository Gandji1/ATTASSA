{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title', $job->title.' – Emplois')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6" x-data="{sent: {{ $postule ? 'true' : 'false' }}, err:''}">
    <a href="{{ route('jobs.index') }}" class="text-sm text-primary">← Emplois</a>

    <div class="card card-body mt-3 space-y-2">
        <h1 class="text-2xl font-bold">{{ $job->title }}</h1>
        <div class="flex items-center gap-2">
            <img src="{{ $job->page?->avatar_url ?? '/images/default-group.svg' }}" class="w-8 h-8 rounded object-cover">
            <span class="text-sm">{{ $job->page?->name }}</span>
        </div>
        <div class="flex flex-wrap gap-2 text-xs">
            <span class="badge badge-muted">{{ $types[$job->type] ?? $job->type }}</span>
            @if($job->is_remote)<span class="badge badge-success">Télétravail</span>@endif
            @if($job->location)<span class="badge badge-muted">{{ $job->location }}</span>@endif
            @if($job->salary_min)<span class="badge badge-primary">
                {{ number_format($job->salary_min, 0, ',', ' ') }}@if($job->salary_max)–{{ number_format($job->salary_max, 0, ',', ' ') }}@endif
                {{ $job->salary_currency }}</span>@endif
        </div>
        <div class="text-xs text-muted">
            Publiée {{ $job->created_at->diffForHumans() }} · {{ $job->applications_count }} candidature(s)
            @if($job->expires_at) · expire le {{ $job->expires_at->format('d/m/Y') }}@endif
        </div>
    </div>

    <div class="card card-body mt-4">
        <h2 class="font-bold mb-2">Description du poste</h2>
        <p class="text-sm whitespace-pre-line">{{ $job->description }}</p>

        @if(is_array($job->requirements) && count($job->requirements))
        <h2 class="font-bold mt-4 mb-2">Profil recherché</h2>
        <ul class="text-sm list-disc pl-5">@foreach($job->requirements as $r)<li>{{ $r }}</li>@endforeach</ul>
        @endif

        @if(is_array($job->benefits) && count($job->benefits))
        <h2 class="font-bold mt-4 mb-2">Avantages</h2>
        <ul class="text-sm list-disc pl-5">@foreach($job->benefits as $b)<li>{{ $b }}</li>@endforeach</ul>
        @endif
    </div>

    @if($job->user_id === auth()->id())
        <div class="card card-body mt-4 text-sm text-muted">
            Vous êtes l'auteur de cette offre. Gérez les candidatures depuis
            <a href="{{ route('jobs.recruiter') }}" class="text-primary">l'espace recruteur</a>.
        </div>
    @else
        <div class="card card-body mt-4" x-show="sent" x-cloak>
            <p class="font-semibold">✅ Votre candidature a été envoyée.</p>
            <a href="{{ route('jobs.applications') }}" class="text-primary text-sm">Suivre mes candidatures</a>
        </div>

        <form class="card card-body mt-4 space-y-3" x-show="!sent" enctype="multipart/form-data" @submit.prevent="
            fetch('{{ route('jobs.apply', $job) }}',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'},body:new FormData($el)})
            .then(r=>r.json().then(d=>{ if(!r.ok) throw new Error(d.message||'Erreur'); sent=true; }))
            .catch(e=>err=e.message)">
            <h2 class="font-bold">Postuler</h2>
            <div><label class="input-label">Lettre de motivation</label>
                <textarea name="cover_letter" rows="6" maxlength="3000" class="textarea w-full"
                          placeholder="Présentez-vous en quelques lignes…"></textarea></div>
            <div><label class="input-label">CV (PDF ou Word, 5 Mo max)</label>
                <input type="file" name="cv" accept=".pdf,.doc,.docx" class="input w-full"></div>
            <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
            <button class="btn btn-primary w-full">Envoyer ma candidature</button>
        </form>
    @endif
</div>
@endsection
