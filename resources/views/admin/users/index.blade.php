@extends('layouts.app')
@section('title','Gestion des utilisateurs')
@section('content')
<div class="adm-large px-3 sm:px-4 py-5">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div>
            <h1 class="text-2xl font-bold"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Gestion des utilisateurs') }}</h1>
            <p class="text-sm text-muted" data-total-membres>{{ $totalMembres }} {{ __('membres inscrits') }}@if($users->total() !== $totalMembres) · {{ $users->total() }} {{ __('affichés par ce filtre') }}@endif</p>
        </div>
        @if($coordonnees)
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.messages.index', array_filter(['country' => request('country')])) }}" class="btn btn-primary btn-sm"><x-icon name="send" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ __('Envoyer un message') }}</a>
            <a href="{{ route('admin.users.export', ['format' => 'xlsx'] + request()->only('q', 'country', 'status', 'role')) }}" class="btn btn-ghost btn-sm" download><x-icon name="download" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> Excel</a>
            <a href="{{ route('admin.users.export', ['format' => 'pdf'] + request()->only('q', 'country', 'status', 'role')) }}" class="btn btn-ghost btn-sm" download><x-icon name="download" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> PDF</a>
        </div>
        @endif
    </div>
    <form method="GET" class="card card-body mb-4 flex flex-wrap gap-3">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ $coordonnees ? __('Nom, numéro, email…') : __('Nom, email…') }}" class="input-field flex-1" style="min-width:14rem">
        <select name="country" class="input-field w-48" aria-label="{{ __('Pays') }}"><option value="">{{ __('Tous les pays') }}</option>@foreach($pays as $iso => $n)<option value="{{ $iso }}" @selected(request('country')===$iso)>{{ \App\Support\Pays::nom($iso) }} ({{ $n }})</option>@endforeach</select>
        <select name="status" class="input-field w-40"><option value="">{{ __('Tous') }}</option><option value="banned" {{ request('status')==='banned'?'selected':'' }}>{{ __('Bannis') }}</option><option value="verified" {{ request('status')==='verified'?'selected':'' }}>{{ __('Vérifiés') }}</option><option value="new" {{ request('status')==='new'?'selected':'' }}>{{ __('Nouveaux') }}</option><option value="warned" {{ request('status')==='warned'?'selected':'' }}>{{ __('Avertis') }}</option><option value="staff" {{ request('status')==='staff'?'selected':'' }}>{{ __('Équipe') }}</option></select>
        <select name="role" class="input-field w-44" aria-label="{{ __('Rôle') }}"><option value="">{{ __('Tous les rôles') }}</option>@foreach(['user'=>'Membres','moderator'=>'Modérateurs','admin'=>'Administrateurs'] as $r=>$l)<option value="{{ $r }}" @selected(request('role')===$r)>{{ __($l) }}</option>@endforeach</select>
        <button type="submit" class="btn-primary">{{ __('Filtrer') }}</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="adm-tableau">
            <thead><tr>
                <th>N°</th><th>{{ __('Membre') }}</th><th>{{ $coordonnees ? __('Téléphone') : __('Contact') }}</th><th>{{ __('Pays') }}</th><th>{{ __('Région') }}</th><th>{{ __('Inscrit le') }}</th><th>{{ __('Statut') }}</th><th>{{ __('Actions') }}</th>
            </tr></thead>
            <tbody>
                @forelse($users as $user)
                @php
                    $staff = $user->hasRole(['super-admin','admin','moderator']);
                    $regions = \App\Services\Ads\AudienceTargeting::regionsDe($user->current_city);
                    $region = $regions ? \Illuminate\Support\Str::afterLast(config("targeting.regions.{$regions[0]}.0"), ' · ') : $user->current_city;
                @endphp
                <tr>
                    <td class="text-muted">{{ $users->firstItem() + $loop->index }}</td>
                    <td><div class="flex items-center gap-2"><img src="{{ $user->avatar_url }}" alt="" class="rounded-full object-cover flex-shrink-0" style="width:1.75rem;height:1.75rem">
                        <span class="adm-nom font-semibold" title="{{ $user->full_name }} {{ '@'.$user->username }}">{{ $user->full_name }}</span></div></td>
                    <td>@if($coordonnees && $user->phone)<a href="tel:{{ $user->phone }}" class="text-primary font-semibold" @if($user->email) title="{{ $user->email }}" @endif>{{ $user->phone }}</a>@else<span class="adm-nom">{{ $user->email ?: '—' }}</span>@endif</td>
                    <td>{{ \App\Support\Pays::nom($user->country) ?? '—' }}</td>
                    <td><span class="adm-nom" title="{{ $user->current_city }}">{{ $region ?: '—' }}</span></td>
                    <td class="text-muted" title="{{ $user->created_at->format('d/m/Y H:i') }}">{{ $user->created_at->format('d/m/y') }}</td>
                    <td>
                        @if($staff)<span class="badge" style="background:#6366f1">{{ ['super-admin'=>'Super-admin','admin'=>'Administrateur','moderator'=>'Modérateur'][$user->roles->first()?->name] ?? $user->roles->first()?->name }}</span>@endif
                        @if($user->warnings_count)<span class="badge" style="background:#f59e0b">{{ $user->warnings_count }} avert.</span>@endif
                        @if($user->is_banned)<span class="badge" style="background:#ef4444">Banni{{ $user->banned_until ? ' → '.$user->banned_until->format('d/m') : '' }}</span>
                        @elseif($staff){{-- le rôle suffit --}}
                        @elseif($user->is_verified)<span class="badge" style="background:#22c55e">{{ __('Vérifié') }}</span>
                        @else<span class="text-xs text-muted">{{ __('Normal') }}</span>@endif
                    </td>
                    <td>
                        <div class="adm-act" x-data="userActions({{ $user->id }})">
                            @if($coordonnees)<a href="{{ route('admin.users.show', $user) }}" class="adm-btn" title="{{ __('Voir la fiche') }}" aria-label="{{ __('Voir la fiche') }}" data-fiche><x-icon name="eye" class="w-4 h-4" /></a>@endif
                            @if(!$staff || auth()->user()->hasRole('super-admin'))
                            @unless($user->id === auth()->id())
                            @if(!$user->is_banned)
                            <button x-on:click="ban()" class="adm-btn text-red-500" title="{{ __('Suspendre') }}" aria-label="{{ __('Suspendre') }}"><x-icon name="ban" class="w-4 h-4" /></button>
                            @else
                            <button x-on:click="post('unban')" class="adm-btn text-green-600" title="{{ __('Débannir') }}" aria-label="{{ __('Débannir') }}"><x-icon name="check-circle" class="w-4 h-4" /></button>
                            @endif
                            <button x-on:click="warn()" class="adm-btn text-yellow-600" title="{{ __('Avertir') }}" aria-label="{{ __('Avertir') }}"><x-icon name="alert" class="w-4 h-4" /></button>
                            @if(!$user->is_verified)<button x-on:click="post('verify')" class="adm-btn text-accent" title="{{ __('Vérifier') }}" aria-label="{{ __('Vérifier') }}"><x-icon name="check" class="w-4 h-4" /></button>@endif
                            @endunless
                            @endif
                            @if(auth()->user()->hasRole('super-admin') && !$staff)
                            <button x-on:click="impersonate()" class="adm-btn" title="{{ __('Se connecter en tant que') }}" aria-label="{{ __('Se connecter en tant que') }}"><x-icon name="user" class="w-4 h-4" /></button>
                            @endif
                            @if(auth()->user()->hasRole(['super-admin','admin']) && !$staff)
                            <button x-on:click="destroy()" class="adm-btn text-red-600" title="{{ __('Supprimer le compte') }}" aria-label="{{ __('Supprimer le compte') }}"><x-icon name="trash" class="w-4 h-4" /></button>
                            @endif
                            @if(\App\Http\Controllers\Admin\UserManagerController::canChangeRole(auth()->user(), $user))
                            @php $current = $user->roles->first()?->name ?? 'user'; @endphp
                            <label class="adm-btn adm-role" title="{{ __('Changer le rôle') }}"><x-icon name="shield" class="w-4 h-4" />
                            <select aria-label="Rôle de {{ $user->full_name }}" x-on:change="setRole($event)" data-current="{{ $current }}">
                                @foreach(['user'=>'Membre','moderator'=>'Modérateur','admin'=>'Administrateur'] as $r=>$l)
                                    @if(in_array($r, \App\Http\Controllers\Admin\UserManagerController::assignableBy(auth()->user()), true))<option value="{{ $r }}" @selected($current===$r)>{{ __($l) }}</option>@endif
                                @endforeach
                            </select></label>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted" style="padding:1.5rem">{{ __('Aucun utilisateur.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="text-xs text-muted mt-2 flex flex-wrap gap-x-3 gap-y-1">
        @foreach(array_filter([$coordonnees ? ['eye', __('Voir la fiche')] : null, ['ban', __('Suspendre')], ['alert', __('Avertir')], ['check', __('Vérifier')], ['shield', __('Changer le rôle')], $coordonnees ? ['trash', __('Supprimer le compte')] : null]) as [$ic, $lib])
            <span><x-icon :name="$ic" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ $lib }}</span>
        @endforeach
    </p>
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
