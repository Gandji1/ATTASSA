@extends('layouts.app')
@section('title',"Journal d'audit")
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="receipt" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Journal d\'audit') }}</h1>
    <form method="GET" class="card card-body mb-4 flex flex-wrap gap-3">
        <select name="action" class="input-field w-56"><option value="">{{ __('Toutes les actions') }}</option>
            @foreach($actions as $a)@php $short = substr($a, 6); @endphp<option value="{{ $short }}" @selected(request('action')===$short)>{{ \App\Support\AuditLabels::action($a) }} ({{ $short }})</option>@endforeach</select>
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Acteur (nom, e-mail) ou IP') }}" class="input-field w-56">
        <input type="number" name="actor" value="{{ request('actor') }}" placeholder="{{ __('ID de l\'acteur') }}" class="input-field w-36">
        <input type="date" name="from" value="{{ request('from') }}" class="input-field"><input type="date" name="to" value="{{ request('to') }}" class="input-field">
        <button class="btn-primary">{{ __('Filtrer') }}</button>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}" class="btn-ghost"><x-icon name="download" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ __('Exporter (CSV)') }}</a>
    </form>
    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="text-muted text-left"><th class="p-2">{{ __('Date') }}</th><th class="p-2">{{ __('Acteur') }}</th><th class="p-2">{{ __('Action') }}</th><th class="p-2">{{ __('Cible') }}</th><th class="p-2">{{ __('Détails') }}</th><th class="p-2">{{ __('IP') }}</th></tr></thead>
            <tbody>
            @forelse($logs as $l)
            @php $t = $l->loggable; $tn = $l->loggable_type ? class_basename($l->loggable_type) : null; @endphp
            <tr class="border-t align-top" style="border-color:var(--c-border)">
                <td class="p-2 whitespace-nowrap" title="{{ $l->created_at->format('d/m/Y H:i:s') }}">{{ $l->created_at->format('d/m/Y H:i') }}<div class="text-[11px] text-muted">{{ $l->created_at->diffForHumans() }}</div></td>
                <td class="p-2">{{ $l->user?->full_name ?? 'Système' }} <span class="text-xs text-muted">#{{ $l->user_id }}</span></td>
                <td class="p-2"><span class="badge badge-muted" title="{{ substr($l->action, 6) }}">{{ \App\Support\AuditLabels::action($l->action) }}</span><div class="text-[10px] text-muted mt-0.5">{{ substr($l->action, 6) }}</div></td>
                <td class="p-2 text-xs">
                    @if($t instanceof \App\Models\User)<a class="underline" href="{{ route('profile.show', $t->username) }}">{{ $t->full_name }}</a> <span class="text-muted">#{{ $l->loggable_id }}</span>
                    @elseif($t && isset($t->name)){{ $t->name }} <span class="text-muted">({{ $tn }} #{{ $l->loggable_id }})</span>
                    @elseif($tn){{ $tn }} #{{ $l->loggable_id }}@else — @endif
                </td>
                <td class="p-2 text-xs text-muted" style="max-width:24rem;word-break:break-word">@foreach(\App\Support\AuditLabels::details($l) as $line)<div>{{ $line }}</div>@endforeach</td>
                <td class="p-2 text-xs text-muted">{{ $l->ip_address }}</td>
            </tr>
            @empty
            <tr><td colspan="6" class="p-6 text-center text-muted">{{ __('Aucune action enregistrée.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
</div>
@endsection
