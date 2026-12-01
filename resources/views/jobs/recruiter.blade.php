{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Espace recruteur')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6" x-data="{onglet:'offres'}">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold">Espace recruteur</h1>
        @if($pages->count())
        <button class="btn btn-primary" @click="$dispatch('open-job-modal')">+ Publier une offre</button>
        @endif
    </div>

    @if(!$pages->count())
    <div class="alert alert-info mb-5">
        Une offre d'emploi est publiée au nom d'une page.
        <a href="{{ route('pages.create') }}" class="text-primary">Créez d'abord une page</a>.
    </div>
    @endif

    <div class="tabs mb-5">
        <button class="tab" :class="onglet==='offres' ? 'tab-item active' : 'tab-item'" @click="onglet='offres'">Mes offres</button>
        <button class="tab" :class="onglet==='candidats' ? 'tab-item active' : 'tab-item'" @click="onglet='candidats'">Candidatures reçues</button>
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
            <span class="badge {{ $job->is_active ? 'badge-success' : 'badge-muted' }}">{{ $job->is_active ? 'En ligne' : 'Fermée' }}</span>
            @if($job->is_active)
            <button class="btn btn-ghost btn-sm"
                    onclick="if(window.confirm('Fermer cette offre ?')) fetch('/jobs/{{ $job->id }}/close',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}}).then(()=>location.reload())">Fermer</button>
            @endif
        </div>
        @empty
        <div class="p-12 text-center text-muted">Vous n'avez publié aucune offre.</div>
        @endforelse
    </div>
    <div x-show="onglet==='offres'" class="mt-4">{{ $jobs->links() }}</div>

    {{-- Candidatures reçues --}}
    <div x-show="onglet==='candidats'" x-cloak class="card card-flush">
        @forelse($applications as $a)
        <div class="flex flex-wrap items-center gap-3 p-4" style="border-bottom:1px solid var(--c-border)">
            <img src="{{ $a->applicant?->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-sm">
            <div class="flex-1 min-w-0">
                <div class="font-semibold">{{ $a->applicant?->full_name }}</div>
                <div class="text-sm text-muted truncate-1">{{ $a->job->title }} · {{ $a->created_at->diffForHumans() }}</div>
            </div>
            @if($a->cv_url)<a href="{{ $a->cv_url }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">CV</a>@endif
            <select class="select" style="width:11rem"
                    onchange="fetch('/job-applications/{{ $a->id }}',{method:'PUT',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json','Content-Type':'application/json'},body:JSON.stringify({status:this.value})}).then(r=>{if(r.ok)this.blur()})">
                @foreach($statuts as $k=>$l)<option value="{{ $k }}" @selected($a->status===$k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        @empty
        <div class="p-12 text-center text-muted">Aucune candidature reçue pour l'instant.</div>
        @endforelse
    </div>

    {{-- Modale : publier une offre --}}
    <div x-data="{open:false, err:''}" @open-job-modal.window="open=true" x-show="open" x-cloak
         class="modal-backdrop" @click.self="open=false">
        <div class="modal modal-lg">
            <div class="modal-header"><h2 class="modal-title">Publier une offre</h2>
                <button class="btn-close" @click="open=false">&times;</button></div>
            <form class="modal-body space-y-3" @submit.prevent="
                fetch('{{ route('jobs.store') }}',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'},body:new FormData($el)})
                .then(r=>r.json().then(d=>{ if(!r.ok) throw new Error(d.message||'Erreur'); location.href='/jobs/'+d.job_id; }))
                .catch(e=>err=e.message)">
                <div><label class="input-label">Page qui recrute</label>
                    <select name="page_id" class="select w-full" required>
                        @foreach($pages as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                    </select></div>
                <div><label class="input-label">Intitulé du poste</label>
                    <input name="title" class="input w-full" maxlength="255" required></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="input-label">Type de contrat</label>
                        <select name="type" class="select w-full" required>
                            @foreach($types as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select></div>
                    <div><label class="input-label">Lieu</label><input name="location" class="input w-full"></div>
                    <div><label class="input-label">Salaire min (XOF)</label><input name="salary_min" type="number" min="0" class="input w-full"></div>
                    <div><label class="input-label">Salaire max (XOF)</label><input name="salary_max" type="number" min="0" class="input w-full"></div>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_remote" value="1"> Poste en télétravail</label>
                <div><label class="input-label">Description</label>
                    <textarea name="description" rows="6" maxlength="10000" class="textarea w-full" required></textarea></div>
                <div><label class="input-label">Date d'expiration (optionnel)</label>
                    <input type="date" name="expires_at" class="input w-full"></div>
                <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
                <button class="btn btn-primary w-full">Publier l'offre</button>
            </form>
        </div>
    </div>
</div>
@endsection
