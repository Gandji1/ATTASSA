@extends('layouts.app')
@section('title','Gestion des utilisateurs')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">👥 Gestion des utilisateurs</h1>
    <form method="GET" class="card mb-4 flex gap-3">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Nom, email…" class="input-field flex-1">
        <select name="status" class="input-field w-40"><option value="">Tous</option><option value="banned" {{ request('status')==='banned'?'selected':'' }}>Bannis</option><option value="verified" {{ request('status')==='verified'?'selected':'' }}>Vérifiés</option><option value="new" {{ request('status')==='new'?'selected':'' }}>Nouveaux</option></select>
        <button type="submit" class="btn-primary">Filtrer</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-3">Utilisateur</th><th class="text-left p-3">Email</th><th class="text-left p-3">Inscrit</th><th class="text-left p-3">Statut</th><th class="text-left p-3">Actions</th>
            </tr></thead>
            <tbody class="divide-y" style="--tw-divide-color:var(--c-border)">
                @forelse($users as $user)
                <tr class="hover:bg-surface transition">
                    <td class="p-3"><div class="flex items-center gap-2"><img src="{{ $user->avatar_url }}" class="avatar avatar-sm"><div><p class="font-semibold">{{ $user->full_name }}</p><p class="text-xs text-muted">@{{ $user->username }}</p></div></div></td>
                    <td class="p-3">{{ $user->email }}</td>
                    <td class="p-3 text-muted">{{ $user->created_at->format('d/m/Y') }}</td>
                    <td class="p-3">
                        @if($user->is_banned)<span class="badge" style="background:#ef4444">Banni</span>
                        @elseif($user->is_verified)<span class="badge" style="background:#22c55e">Vérifié</span>
                        @else<span class="px-2 py-0.5 text-xs rounded-full bg-surface text-muted">Normal</span>@endif
                    </td>
                    <td class="p-3">
                        <div class="flex gap-1">
                            @if(!$user->is_banned)
                            <button onclick="const r=prompt('Raison du ban :');if(r)fetch('/admin/users/{{ $user->id }}/ban',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({reason:r})}).then(()=>location.reload())" class="text-xs btn-ghost text-red-500">Ban</button>
                            @else
                            <button onclick="fetch('/admin/users/{{ $user->id }}/unban',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="text-xs btn-ghost text-green-600">Débannir</button>
                            @endif
                            @if(!$user->is_verified)
                            <button onclick="fetch('/admin/users/{{ $user->id }}/verify',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="text-xs btn-ghost text-accent">✓ Vérifier</button>
                            @endif
                            <button onclick="fetch('/admin/users/{{ $user->id }}/impersonate',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>window.location='/')" class="text-xs btn-ghost">👤</button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="p-6 text-center text-muted">Aucun utilisateur.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
</div>
@endsection
