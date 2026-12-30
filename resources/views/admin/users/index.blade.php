@extends('layouts.app')
@section('title','Gestion des utilisateurs')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-1"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Gestion des utilisateurs') }}</h1>
    <p class="text-sm text-muted mb-6" data-total-membres>{{ $totalMembres }} {{ __('membres inscrits') }}@if($users->total() !== $totalMembres) · {{ $users->total() }} {{ __('affichés par ce filtre') }}@endif</p>
    <form method="GET" class="card card-body mb-4 flex flex-wrap gap-3">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ $coordonnees ? __('Nom, numéro, email…') : __('Nom, email…') }}" class="input-field flex-1" style="min-width:14rem">
        <select name="country" class="input-field w-48" aria-label="{{ __('Pays') }}"><option value="">{{ __('Tous les pays') }}</option>@foreach($pays as $iso => $n)<option value="{{ $iso }}" @selected(request('country')===$iso)>{{ \App\Support\Pays::nom($iso) }} ({{ $n }})</option>@endforeach</select>
        <select name="status" class="input-field w-40"><option value="">{{ __('Tous') }}</option><option value="banned" {{ request('status')==='banned'?'selected':'' }}>{{ __('Bannis') }}</option><option value="verified" {{ request('status')==='verified'?'selected':'' }}>{{ __('Vérifiés') }}</option><option value="new" {{ request('status')==='new'?'selected':'' }}>{{ __('Nouveaux') }}</option><option value="warned" {{ request('status')==='warned'?'selected':'' }}>{{ __('Avertis') }}</option><option value="staff" {{ request('status')==='staff'?'selected':'' }}>{{ __('Équipe') }}</option></select>
        <select name="role" class="input-field w-44" aria-label="{{ __('Rôle') }}"><option value="">{{ __('Tous les rôles') }}</option>@foreach(['user'=>'Membres','moderator'=>'Modérateurs','admin'=>'Administrateurs'] as $r=>$l)<option value="{{ $r }}" @selected(request('role')===$r)>{{ __($l) }}</option>@endforeach</select>
        <button type="submit" class="btn-primary">{{ __('Filtrer') }}</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-3">{{ __('Utilisateur') }}</th><th class="text-left p-3">{{ __('Contact') }}</th><th class="text-left p-3">{{ __('Pays / Région') }}</th><th class="text-left p-3">{{ __('Statut') }}</th><th class="text-left p-3">{{ __('Actions') }}</th>
            </tr></thead>
            <tbody class="divide-y" style="--tw-divide-color:var(--c-border)">
                @forelse($users as $user)
                <tr class="hover:bg-surface transition">
                    <td class="p-3"><div class="flex items-center gap-2"><img src="{{ $user->avatar_url }}" class="avatar avatar-sm"><div><p class="font-semibold">{{ $user->full_name }}</p><p class="text-xs text-muted">{{ '@'.$user->username }}</p><p class="text-xs text-muted">{{ __('Inscrit') }} {{ $user->created_at->format('d/m/Y') }}</p>@if($coordonnees)<a href="{{ route('admin.users.show', $user) }}" class="text-xs text-primary" data-fiche>{{ __('Voir la fiche') }}</a>@endif</div></div></td>
                    <td class="p-3">@if($coordonnees)<p class="whitespace-nowrap font-semibold">@if($user->phone)<a href="tel:{{ $user->phone }}" class="text-primary">{{ $user->phone }}</a>@else — @endif</p>@endif<p class="text-xs text-muted">{{ $user->email }}</p></td>
                    <td class="p-3">@php $regions = \App\Services\Ads\AudienceTargeting::regionsDe($user->current_city); @endphp {{ \App\Support\Pays::nom($user->country) ?? '—' }}@if($user->current_city)<p class="text-xs text-muted">{{ $regions ? config("targeting.regions.{$regions[0]}.0") : $user->current_city }}</p>@endif</td>
                    <td class="p-3">
                        @if($user->hasRole(['super-admin','admin','moderator']))<span class="badge" style="background:#6366f1">{{ ['super-admin'=>'Super-admin','admin'=>'Administrateur','moderator'=>'Modérateur'][$user->roles->first()?->name] ?? $user->roles->first()?->name }}</span>@endif
                        @if($user->warnings_count)<span class="badge" style="background:#f59e0b">{{ $user->warnings_count }} avert.</span>@endif
                        @if($user->is_banned)<span class="badge" style="background:#ef4444">Banni{{ $user->banned_until ? ' → '.$user->banned_until->format('d/m') : '' }}</span>
                        @elseif($user->is_verified)<span class="badge" style="background:#22c55e">{{ __('Vérifié') }}</span>
                        @else<span class="px-2 py-0.5 text-xs rounded-full bg-surface text-muted">{{ __('Normal') }}</span>@endif
                    </td>
                    <td class="p-3">
                        @php $staff = $user->hasRole(['super-admin','admin','moderator']); @endphp
                        <div class="flex flex-wrap gap-1" style="min-width:9rem" x-data="userActions({{ $user->id }})">
                            @if(!$staff || auth()->user()->hasRole('super-admin'))
                            @unless($user->id === auth()->id())
                            @if(!$user->is_banned)
                            <button x-on:click="ban()" class="text-xs btn-ghost text-red-500">{{ __('Suspendre') }}</button>
                            @else
                            <button x-on:click="post('unban')" class="text-xs btn-ghost text-green-600">{{ __('Débannir') }}</button>
                            @endif
                            <button x-on:click="warn()" class="text-xs btn-ghost text-yellow-600">{{ __('Avertir') }}</button>
                            @if(!$user->is_verified)<button x-on:click="post('verify')" class="text-xs btn-ghost text-accent">{{ __('✓ Vérifier') }}</button>@endif
                            @endunless
                            @endif
                            @if(\App\Http\Controllers\Admin\UserManagerController::canChangeRole(auth()->user(), $user))
                            @php $current = $user->roles->first()?->name ?? 'user'; @endphp
                            <select class="text-xs input-field py-0.5 w-auto" aria-label="Rôle de {{ $user->full_name }}" x-on:change="setRole($event)" data-current="{{ $current }}">
                                @foreach(['user'=>'Membre','moderator'=>'Modérateur','admin'=>'Administrateur'] as $r=>$l)
                                    @if(in_array($r, \App\Http\Controllers\Admin\UserManagerController::assignableBy(auth()->user()), true))<option value="{{ $r }}" @selected($current===$r)>{{ __($l) }}</option>@endif
                                @endforeach
                            </select>
                            @endif
                            @if(auth()->user()->hasRole('super-admin') && !$staff)
                            <button x-on:click="impersonate()" class="text-xs btn-ghost" title="{{ __('Se connecter en tant que') }}"><x-icon name="user" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>
                            @endif
                            @if(auth()->user()->hasRole(['super-admin','admin']) && !$staff)
                            <button x-on:click="destroy()" class="text-xs btn-ghost text-red-600" title="{{ __('Supprimer le compte') }}"><x-icon name="trash" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="p-6 text-center text-muted">{{ __('Aucun utilisateur.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
</div>
@push('scripts')
<script>
function userActions(id){
    return {
        async post(path, body){ await window.act(`/admin/users/${id}/${path}`, 'POST', body || null); location.reload(); },
        ban(){ const r = prompt('Motif de la suspension :'); if(!r) return; const d = prompt('Durée en jours (0 = définitive, administrateurs seulement) :', '7'); if(d === null) return; this.post('ban', {reason:r, days:Number(d)}); },
        async setRole(e){ const sel = e.target, to = sel.value, from = sel.dataset.current; const noms = {user:'membre', moderator:'modérateur', admin:'administrateur'}; if(!confirm(`Changer le rôle de ce compte en « ${noms[to]} » ?`)){ sel.value = from; return; } try { await window.act(`/admin/users/${id}/role`, 'POST', {role: to}); location.reload(); } catch(err){ sel.value = from; } },
        warn(){ const r = prompt("Motif de l'avertissement :"); if(r) this.post('warn', {reason:r}); },
        async impersonate(){ if(!confirm('Se connecter en tant que cet utilisateur ?')) return; const f=document.createElement('form'); f.method='POST'; f.action=`/admin/users/${id}/impersonate`; f.innerHTML='<input name="_token" value="'+window.csrfToken+'">'; document.body.appendChild(f); f.submit(); },
        async destroy(){ if(!confirm('Supprimer ce compte ?')) return; await window.act(`/admin/users/${id}`, 'DELETE'); location.reload(); },
    };
}
</script>
@endpush
@endsection
