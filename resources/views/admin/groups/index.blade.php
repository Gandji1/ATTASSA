{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Gestion des groupes')
@section('content')
@php $privacites = ['public'=>'Public','private'=>'Privé','secret'=>'Secret']; @endphp
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">👪 Gestion des groupes</h1>

    <form method="GET" class="card card-body mb-4 flex flex-wrap gap-3">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Nom du groupe…" class="input-field flex-1">
        <select name="privacy" class="input-field w-40">
            <option value="">Toutes</option>
            @foreach($privacites as $k=>$l)<option value="{{ $k }}" @selected(request('privacy')===$k)>{{ $l }}</option>@endforeach
        </select>
        <button type="submit" class="btn-primary">Filtrer</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-3">Groupe</th>
                <th class="text-left p-3">Créateur</th>
                <th class="text-right p-3">Membres</th>
                <th class="text-left p-3">Visibilité</th>
                <th class="text-left p-3">Statut</th>
                <th class="text-left p-3">Actions</th>
            </tr></thead>
            <tbody class="divide-y" style="--tw-divide-color:var(--c-border)">
            @forelse($groups as $g)
                <tr class="hover:bg-surface transition">
                    <td class="p-3"><a href="{{ route('groups.show', $g) }}" class="font-semibold">{{ $g->name }}</a>
                        <p class="text-xs text-muted">créé le {{ $g->created_at->format('d/m/Y') }}</p></td>
                    <td class="p-3">{{ $g->owner?->full_name }}</td>
                    <td class="p-3 text-right">{{ number_format($g->members_count) }}</td>
                    <td class="p-3 text-muted">{{ $privacites[$g->privacy] ?? $g->privacy }}</td>
                    <td class="p-3">
                        <span class="badge {{ $g->is_active ? 'badge-success' : 'badge-danger' }}">{{ $g->is_active ? 'Actif' : 'Suspendu' }}</span>
                    </td>
                    <td class="p-3">
                        <div class="flex gap-1">
                            @if($g->is_active)
                            <button class="text-xs btn-ghost" style="color:#b45309"
                                onclick="if(confirm('Suspendre ce groupe ?'))fetch('{{ route('admin.groups.suspend', $g) }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}}).then(()=>location.reload())">Suspendre</button>
                            @else
                            <button class="text-xs btn-ghost" style="color:#16a34a"
                                onclick="fetch('{{ route('admin.groups.restore', $g) }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}}).then(()=>location.reload())">Réactiver</button>
                            @endif
                            <button class="text-xs btn-ghost" style="color:#dc2626"
                                onclick="if(confirm('Supprimer définitivement ce groupe ?'))fetch('{{ route('admin.groups.destroy', $g) }}',{method:'DELETE',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}}).then(()=>location.reload())">Supprimer</button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-12 text-center text-muted">Aucun groupe.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $groups->withQueryString()->links() }}</div>
</div>
@endsection
