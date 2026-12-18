{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Gestion des pages')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">📄 Gestion des pages</h1>

    <form method="GET" class="card card-body mb-4 flex flex-wrap gap-3">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Nom de la page…" class="input-field flex-1">
        <input type="text" name="category" value="{{ request('category') }}" placeholder="Catégorie" class="input-field w-48">
        <button type="submit" class="btn-primary">Filtrer</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-3">Page</th>
                <th class="text-left p-3">Propriétaire</th>
                <th class="text-right p-3">Abonnés</th>
                <th class="text-left p-3">Statut</th>
                <th class="text-left p-3">Actions</th>
            </tr></thead>
            <tbody class="divide-y" style="--tw-divide-color:var(--c-border)">
            @forelse($pages as $p)
                <tr class="hover:bg-surface transition">
                    <td class="p-3">
                        <div class="flex items-center gap-2">
                            <img src="{{ $p->avatar_url }}" class="w-8 h-8 rounded object-cover" alt="">
                            <div>
                                <a href="{{ route('pages.show', $p) }}" class="font-semibold">{{ $p->name }}</a>
                                <p class="text-xs text-muted">{{ $p->category }}</p>
                            </div>
                        </div>
                    </td>
                    <td class="p-3">{{ $p->owner?->full_name }}</td>
                    <td class="p-3 text-right">{{ number_format($p->followers_count) }}</td>
                    <td class="p-3">
                        @if($p->is_banned)<span class="badge badge-danger">Suspendue</span>
                        @elseif($p->is_verified)<span class="badge badge-success">Vérifiée</span>
                        @elseif($p->is_published)<span class="badge badge-muted">En ligne</span>
                        @else<span class="badge badge-muted">Hors ligne</span>@endif
                    </td>
                    <td class="p-3">
                        <div class="flex gap-1">
                            @if(!$p->is_verified)
                            <button class="text-xs btn-ghost text-accent"
                                onclick="fetch('{{ route('admin.pages.verify', $p) }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}}).then(()=>location.reload())">✓ Vérifier</button>
                            @endif
                            @if($p->is_banned)
                            <button class="text-xs btn-ghost" style="color:#16a34a"
                                onclick="fetch('{{ route('admin.pages.restore', $p) }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}}).then(()=>location.reload())">Réactiver</button>
                            @else
                            <button class="text-xs btn-ghost" style="color:#b45309"
                                onclick="if(confirm('Suspendre cette page ?'))fetch('{{ route('admin.pages.suspend', $p) }}',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}}).then(()=>location.reload())">Suspendre</button>
                            @endif
                            <button class="text-xs btn-ghost" style="color:#dc2626"
                                onclick="if(confirm('Supprimer définitivement cette page ?'))fetch('{{ route('admin.pages.destroy', $p) }}',{method:'DELETE',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}}).then(()=>location.reload())">Supprimer</button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-12 text-center text-muted">Aucune page.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $pages->withQueryString()->links() }}</div>
</div>
@endsection
