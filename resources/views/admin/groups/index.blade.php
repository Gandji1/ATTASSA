@extends('layouts.app')
@section('title','Gestion des groupes')
@section('content')
@php $privacites = ['public'=>__('Public'),'private'=>__('Privé'),'secret'=>__('Secret')]; @endphp
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-4"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Gestion des groupes') }}</h1>

    <div class="flex gap-2 flex-wrap mb-4">
        @foreach(\App\Http\Controllers\Admin\GroupManagerController::STATUTS as $k => $l)
        <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" class="badge {{ $statut === $k ? 'badge-success' : 'badge-muted' }}" style="padding:.4rem .8rem;font-size:.8rem">{{ $l }} · {{ number_format($compteurs[$k]) }}</a>
        @endforeach
    </div>

    <form method="GET" class="card card-body mb-4 flex flex-wrap gap-3">
        <input type="hidden" name="status" value="{{ $statut }}">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('Nom du groupe, nom, e-mail ou téléphone du créateur…') }}" class="input-field flex-1" style="min-width:14rem">
        <select name="privacy" class="input-field w-40">
            <option value="">{{ __('Toutes visibilités') }}</option>
            @foreach($privacites as $k=>$l)<option value="{{ $k }}" @selected(request('privacy')===$k)>{{ __($l) }}</option>@endforeach
        </select>
        <select name="sort" class="input-field w-44">
            <option value="">{{ __('Plus récents') }}</option>
            <option value="members" @selected(request('sort') === 'members')>{{ __('Plus de membres') }}</option>
            <option value="reported" @selected(request('sort') === 'reported')>{{ __('Plus signalés') }}</option>
        </select>
        <button type="submit" class="btn-primary">{{ __('Filtrer') }}</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-3">{{ __('Groupe') }}</th>
                <th class="text-left p-3">{{ __('Créateur') }}</th>
                <th class="text-right p-3">{{ __('Membres') }}</th>
                <th class="text-right p-3">{{ __('Publications') }}</th>
                <th class="text-left p-3">{{ __('Visibilité') }}</th>
                <th class="text-left p-3">{{ __('Statut') }}</th>
                <th class="text-left p-3">{{ __('Actions') }}</th>
            </tr></thead>
            <tbody class="divide-y" style="--tw-divide-color:var(--c-border)">
            @forelse($groups as $g)
                @php $nb = (int) ($signalements[$g->id] ?? 0); $info = $posts[$g->id] ?? null; $suspendu = $g->is_banned || ! $g->is_active; @endphp
                <tr class="hover:bg-surface transition">
                    <td class="p-3"><a href="{{ route('groups.show', $g) }}" target="_blank" rel="noopener" class="font-semibold">{{ $g->name }}</a>
                        <p class="text-xs text-muted">créé le {{ $g->created_at->format('d/m/Y') }}</p></td>
                    <td class="p-3">
                        @if($g->owner)<a href="{{ route('profile.show', $g->owner->username ?? $g->owner->id) }}" target="_blank" rel="noopener" class="underline">{{ $g->owner->full_name }}</a>
                            @if($g->owner->is_banned)<span class="badge badge-danger ml-1">{{ __('compte suspendu') }}</span>@endif
                        @else —@endif
                    </td>
                    <td class="p-3 text-right">{{ number_format($g->membres_n) }}</td>
                    <td class="p-3 text-right">{{ number_format($info->n ?? 0) }}@if($info?->last_at)<p class="text-[11px] text-muted">dernière {{ \Illuminate\Support\Carbon::parse($info->last_at)->diffForHumans() }}</p>@endif</td>
                    <td class="p-3 text-muted">{{ $privacites[$g->privacy] ?? $g->privacy }}</td>
                    <td class="p-3">
                        <span class="badge {{ $suspendu ? 'badge-danger' : 'badge-success' }}">{{ $suspendu ? 'Suspendu' : 'Actif' }}</span>
                        @if($suspendu && $g->suspension_reason)<p class="text-[11px] text-muted mt-1" style="max-width:14rem">{{ $g->suspension_reason }}@if($g->suspended_at) · {{ $g->suspended_at->format('d/m/Y') }}@endif</p>@endif
                        @if($nb)<a href="{{ route('admin.moderation.index') }}" class="badge badge-warning ml-1" title="{{ __('Signalements en attente') }}">{{ $nb }} signalement{{ $nb > 1 ? 's' : '' }}</a>@endif
                    </td>
                    <td class="p-3">
                        <div class="flex gap-1 flex-wrap">
                            @if(! $suspendu)
                            <button class="text-xs btn-ghost" style="color:#b45309"
                                onclick="const r=prompt('Motif de la suspension (obligatoire, communiqué au créateur) :','');if(r&&r.trim().length>=3)act('{{ route('admin.groups.suspend', $g) }}','POST',{reason:r.trim()}).then(()=>location.reload()).catch(()=>{})">{{ __('Suspendre') }}</button>
                            @else
                            <button class="text-xs btn-ghost" style="color:#16a34a"
                                onclick="act('{{ route('admin.groups.restore', $g) }}','POST').then(()=>location.reload()).catch(()=>{})">{{ __('Réactiver') }}</button>
                            @endif
                            @role('super-admin|admin')
                            <button class="text-xs btn-ghost" style="color:#dc2626"
                                onclick="if(prompt('Suppression définitive de « {{ e(addslashes($g->name)) }} » ({{ (int) $g->membres_n }} membre(s)). Tapez SUPPRIMER pour confirmer.')==='SUPPRIMER')act('{{ route('admin.groups.destroy', $g) }}','DELETE').then(()=>location.reload()).catch(()=>{})">{{ __('Supprimer') }}</button>
                            @endrole
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="p-12 text-center text-muted">{{ __('Aucun groupe ne correspond.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $groups->links() }}</div>
</div>
@endsection
