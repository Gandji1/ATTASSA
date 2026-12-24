@extends('layouts.app')
@section('title', $job ? "Modifier l'offre" : 'Publier une offre')
@section('content')
@php $editing = (bool) $job; @endphp
<div class="max-w-2xl mx-auto px-4 py-6">
    <a href="{{ $editing ? route('jobs.show', $job) : route('jobs.recruiter') }}" class="text-sm text-primary">← {{ $editing ? "Retour à l'offre" : 'Espace recruteur' }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-4">{{ $editing ? "Modifier l'offre" : 'Publier une offre' }}</h1>
    <form id="job-form" class="card card-body space-y-3" data-action="{{ $editing ? route('jobs.update', $job) : route('jobs.store') }}">
        <div><label class="input-label">{{ __('Page qui recrute') }}</label>
            <select name="page_id" class="select w-full" {{ $editing ? 'disabled' : 'required' }}>
                @foreach($pages as $p)<option value="{{ $p->id }}" @selected($pageId === $p->id)>{{ $p->name }}</option>@endforeach
            </select></div>
        <div><label class="input-label">{{ __('Intitulé du poste') }}</label><input name="title" class="input w-full" maxlength="255" required value="{{ $job?->title }}"></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="input-label">{{ __('Type de contrat') }}</label>
                <select name="type" class="select w-full" required>@foreach($types as $k=>$l)<option value="{{ $k }}" @selected($job?->type === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="input-label">{{ __('Secteur') }}</label><input name="category" maxlength="80" class="input w-full" value="{{ $job?->category }}"></div>
            <div><label class="input-label">{{ __('Lieu') }}</label><input name="location" class="input w-full" value="{{ $job?->location }}"></div>
            <div><label class="input-label">{{ __('Rémunération par') }}</label>
                <select name="salary_period" class="select w-full">@foreach($periods as $k=>$l)<option value="{{ $k }}" @selected(($job?->salary_period ?? 'month') === $k)>{{ ucfirst($l) }}</option>@endforeach</select></div>
            <div><label class="input-label">{{ __('Salaire min (XOF)') }}</label><input name="salary_min" type="number" min="0" class="input w-full" value="{{ $job?->salary_min !== null ? (int) $job->salary_min : '' }}"></div>
            <div><label class="input-label">{{ __('Salaire max (XOF)') }}</label><input name="salary_max" type="number" min="0" class="input w-full" value="{{ $job?->salary_max !== null ? (int) $job->salary_max : '' }}"></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_remote" value="1" @checked($job?->is_remote)> {{ __('Poste en télétravail') }}</label>
        <div><label class="input-label">{{ __('Description') }}</label><textarea name="description" rows="6" maxlength="10000" class="textarea w-full" required>{{ $job?->description }}</textarea></div>
        <div><label class="input-label">{{ __('Profil recherché (une ligne par critère)') }}</label><textarea name="requirements" rows="4" class="textarea w-full">{{ is_array($job?->requirements) ? implode("\n", $job->requirements) : '' }}</textarea></div>
        <div><label class="input-label">{{ __('Avantages (une ligne par avantage)') }}</label><textarea name="benefits" rows="3" class="textarea w-full">{{ is_array($job?->benefits) ? implode("\n", $job->benefits) : '' }}</textarea></div>
        <div><label class="input-label">{{ __('Date d\'expiration (optionnel)') }}</label><input type="date" name="expires_at" class="input w-full" value="{{ $job?->expires_at?->format('Y-m-d') }}"></div>
        <p id="job-error" class="text-sm" style="color:#dc2626"></p>
        <button id="job-submit" class="btn btn-primary w-full">{{ $editing ? 'Enregistrer' : "Publier l'offre" }}</button>
    </form>
</div>
@push('scripts')
<script>
document.getElementById('job-form').addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.target, err = document.getElementById('job-error'), btn = document.getElementById('job-submit');
    const body = Object.fromEntries(new FormData(form).entries());
    body.is_remote = form.is_remote.checked;
    Object.keys(body).forEach(k => { if (body[k] === '') body[k] = null; });
    err.textContent = ''; btn.disabled = true;
    try {
        const d = await window.act(form.dataset.action, '{{ $editing ? 'PUT' : 'POST' }}', body, {silent:true});
        location.href = '/jobs/' + d.job_id;
    } catch (x) { err.textContent = x.message; } finally { btn.disabled = false; }
});
</script>
@endpush
@endsection
