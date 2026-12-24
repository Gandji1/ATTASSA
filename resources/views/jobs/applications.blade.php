{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Mes candidatures')
@section('content')
@php $couleurs = ['applied'=>'badge-muted','viewed'=>'badge-primary','shortlisted'=>'badge-primary','interview'=>'badge-warning','rejected'=>'badge-danger','hired'=>'badge-success']; @endphp
<div class="max-w-4xl mx-auto px-4 py-6">
    <a href="{{ route('jobs.index') }}" class="text-sm text-primary">{{ __('← Emplois') }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-5">{{ __('Mes candidatures') }}</h1>

    <div class="card card-flush">
        @forelse($applications as $a)
        <div class="flex flex-wrap items-center gap-3 p-4" style="border-bottom:1px solid var(--c-border)">
            <img src="{{ $a->job->page?->avatar_url ?? '/images/default-group.svg' }}" class="w-10 h-10 rounded object-cover">
            <div class="flex-1 min-w-0">
                <a href="{{ route('jobs.show', $a->job) }}" class="font-semibold">{{ $a->job->title }}</a>
                <div class="text-sm text-muted">{{ $a->job->page?->name }} · envoyée {{ $a->created_at->diffForHumans() }}</div>
            </div>
            <span class="badge {{ $couleurs[$a->status] ?? 'badge-muted' }}">{{ $statuts[$a->status] ?? $a->status }}</span>
            @if($a->status !== 'hired')
            <button class="btn btn-ghost btn-sm" onclick="if(confirm('Retirer cette candidature ?')) window.act('{{ route('jobs.applications.withdraw', $a) }}','DELETE').then(()=>location.reload())">{{ __('Retirer') }}</button>
            @endif
        </div>
        @empty
        <div class="p-12 text-center text-muted">
            {{ __('Vous n\'avez postulé à aucune offre.') }}
            <a href="{{ route('jobs.index') }}" class="text-primary">{{ __('Voir les offres') }}</a>.
        </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $applications->links() }}</div>
</div>
@endsection
