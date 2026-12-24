{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Emplois')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold">{{ __('Emplois') }}</h1>
        <div class="flex gap-2">
            <a href="{{ route('jobs.applications') }}" class="btn btn-ghost">{{ __('Mes candidatures') }}</a>
            <a href="{{ route('jobs.recruiter') }}" class="btn btn-primary">{{ __('Espace recruteur') }}</a>
        </div>
    </div>

    <form method="GET" class="card card-body mb-5 grid grid-cols-2 md:grid-cols-5 gap-2 items-end">
        <input name="q" value="{{ request('q') }}" placeholder="{{ __('Poste, mot-clé…') }}" class="input col-span-2">
        <select name="type" class="select">
            <option value="">{{ __('Contrat') }}</option>
            @foreach($types as $k=>$l)<option value="{{ $k }}" @selected(request('type')===$k)>{{ __($l) }}</option>@endforeach
        </select>
        <input name="location" value="{{ request('location') }}" placeholder="{{ __('Ville') }}" class="input">
        <button class="btn btn-primary">{{ __('Rechercher') }}</button>
        <input name="category" value="{{ request('category') }}" placeholder="{{ __('Secteur') }}" class="input">
        <input name="salary_min" type="number" min="0" value="{{ request('salary_min') }}" placeholder="{{ __('Salaire min (XOF)') }}" class="input">
        <select name="sort" class="select"><option value="recent">{{ __('Plus récentes') }}</option><option value="salary" @selected(request('sort')==='salary')>{{ __('Salaire décroissant') }}</option></select>
        <label class="flex items-center gap-2 text-sm col-span-2">
            <input type="checkbox" name="remote" value="1" @checked(request('remote'))> {{ __('Télétravail uniquement') }}
        </label>
    </form>

    <div class="space-y-3">
        @forelse($jobs as $job)
        <a href="{{ route('jobs.show', $job) }}" class="card card-body flex gap-3 hover:shadow-lg transition">
            <img src="{{ $job->page?->avatar_url ?? '/images/default-group.svg' }}" class="w-12 h-12 rounded object-cover flex-shrink-0" alt="">
            <div class="flex-1 min-w-0">
                <div class="font-semibold">{{ $job->title }}</div>
                <div class="text-sm text-muted">{{ $job->page?->name }}</div>
                <div class="flex flex-wrap gap-2 mt-2 text-xs">
                    <span class="badge badge-muted">{{ $types[$job->type] ?? $job->type }}</span>
                    @if($job->is_remote)<span class="badge badge-success">{{ __('Télétravail') }}</span>@endif
                    @if($job->location)<span class="badge badge-muted">{{ $job->location }}</span>@endif
                    @if($job->salary_min)<span class="badge badge-primary">
                        {{ number_format($job->salary_min, 0, ',', ' ') }}@if($job->salary_max)–{{ number_format($job->salary_max, 0, ',', ' ') }}@endif
                        {{ $job->salary_currency }}/{{ ['hour'=>'h','day'=>'jour','month'=>'mois','year'=>'an'][$job->salary_period] ?? $job->salary_period }}</span>@endif
                </div>
            </div>
            <div class="text-xs text-muted whitespace-nowrap self-start text-right">{{ $job->created_at->diffForHumans() }}
                @if(in_array($job->id, $applied))<div class="badge badge-success mt-1">{{ __('Déjà postulé') }}</div>@endif</div>
        </a>
        @empty
        <x-empty icon="💼" :title="__('Aucune offre ne correspond')" :text="__('Modifiez vos critères, ou publiez vous-même une offre depuis l\'espace recruteur.')" :href="route('jobs.recruiter')" action="Espace recruteur"/>
        @endforelse
    </div>
    <div class="mt-6">{{ $jobs->withQueryString()->links() }}</div>
</div>
@endsection
