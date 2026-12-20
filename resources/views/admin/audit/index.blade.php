@extends('layouts.app')
@section('title',"Journal d'audit")
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="receipt" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Journal d'audit</h1>
    <form method="GET" class="card card-body mb-4 flex flex-wrap gap-3">
        <select name="action" class="input-field w-56"><option value="">Toutes les actions</option>
            @foreach($actions as $a)@php $short = substr($a, 6); @endphp<option value="{{ $short }}" @selected(request('action')===$short)>{{ $short }}</option>@endforeach</select>
        <input type="number" name="actor" value="{{ request('actor') }}" placeholder="ID de l'acteur" class="input-field w-40">
        <input type="date" name="from" value="{{ request('from') }}" class="input-field"><input type="date" name="to" value="{{ request('to') }}" class="input-field">
        <button class="btn-primary">Filtrer</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="text-muted text-left"><th class="p-2">Date</th><th class="p-2">Acteur</th><th class="p-2">Action</th><th class="p-2">Cible</th><th class="p-2">Détails</th><th class="p-2">IP</th></tr></thead>
            <tbody>
            @forelse($logs as $l)
            <tr class="border-t" style="border-color:var(--c-border)">
                <td class="p-2 whitespace-nowrap">{{ $l->created_at->format('d/m/Y H:i') }}</td>
                <td class="p-2">{{ $l->user?->full_name }} <span class="text-xs text-muted">#{{ $l->user_id }}</span></td>
                <td class="p-2"><span class="badge badge-muted">{{ substr($l->action, 6) }}</span></td>
                <td class="p-2 text-xs">{{ $l->loggable_type ? class_basename($l->loggable_type).' #'.$l->loggable_id : '—' }}</td>
                <td class="p-2 text-xs text-muted" style="max-width:22rem;word-break:break-word">{{ $l->metadata ? json_encode($l->metadata, JSON_UNESCAPED_UNICODE) : '' }}</td>
                <td class="p-2 text-xs text-muted">{{ $l->ip_address }}</td>
            </tr>
            @empty
            <tr><td colspan="6" class="p-6 text-center text-muted">Aucune action enregistrée.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
</div>
@endsection
