@extends('layouts.app')
@section('title','Gestion des pages')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-4"><x-icon name="file" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Gestion des pages') }}</h1>

    {{-- États avec compteurs --}}
    <div class="flex gap-2 flex-wrap mb-4">
        @foreach(\App\Http\Controllers\Admin\PageManagerController::STATUTS as $k => $l)
        <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" class="badge {{ $statut === $k ? 'badge-success' : 'badge-muted' }}" style="padding:.4rem .8rem;font-size:.8rem">{{ $l }} · {{ number_format($compteurs[$k]) }}</a>
        @endforeach
    </div>

    <form method="GET" class="card card-body mb-4 flex flex-wrap gap-3">
        <input type="hidden" name="status" value="{{ $statut }}">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="{{ __('Nom de la page, nom, e-mail ou téléphone du propriétaire…') }}" class="input-field flex-1" style="min-width:14rem">
        <select name="category" class="input-field w-48">
            <option value="">{{ __('Toutes catégories') }}</option>
            @foreach($categories as $c)<option value="{{ $c }}" @selected(request('category') === $c)>{{ $c }}</option>@endforeach
        </select>
        <select name="sort" class="input-field w-44">
            <option value="">{{ __('Plus récentes') }}</option>
            <option value="followers" @selected(request('sort') === 'followers')>{{ __('Plus d\'abonnés') }}</option>
            <option value="reported" @selected(request('sort') === 'reported')>{{ __('Plus signalées') }}</option>
        </select>
        <button type="submit" class="btn-primary">{{ __('Filtrer') }}</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-3">{{ __('Page') }}</th>
                <th class="text-left p-3">{{ __('Propriétaire') }}</th>
                <th class="text-right p-3">{{ __('Abonnés') }}</th>
                <th class="text-right p-3">{{ __('Publications') }}</th>
                <th class="text-left p-3">{{ __('Statut') }}</th>
                <th class="text-left p-3">{{ __('Actions') }}</th>
            </tr></thead>
            <tbody class="divide-y" style="--tw-divide-color:var(--c-border)">
            @forelse($pages as $p)
                @php $nb = (int) ($signalements[$p->id] ?? 0); $abo = (int) ($abonnes[$p->id] ?? 0); $info = $posts[$p->id] ?? null; @endphp
                <tr class="hover:bg-surface transition">
                    <td class="p-3">
                        <div class="flex items-center gap-2">
                            <img src="{{ $p->avatar_url }}" class="w-8 h-8 rounded object-cover" alt="" loading="lazy">
                            <div>
                                <a href="{{ route('pages.show', $p) }}" target="_blank" rel="noopener" class="font-semibold">{{ $p->name }}</a>
                                <p class="text-xs text-muted">{{ $p->category }} · créée le {{ $p->created_at->format('d/m/Y') }}</p>
                            </div>
                        </div>
                    </td>
                    <td class="p-3">
                        @if($p->owner)<a href="{{ route('profile.show', $p->owner->username ?? $p->owner->id) }}" target="_blank" rel="noopener" class="underline">{{ $p->owner->full_name }}</a>
                            @if($p->owner->is_banned)<span class="badge badge-danger ml-1">{{ __('compte suspendu') }}</span>@endif
                        @else —@endif
                    </td>
                    <td class="p-3 text-right">{{ number_format($p->followers_count) }}@if($abo)<p class="text-[11px] text-muted">{{ $abo }} abonné{{ $abo > 1 ? 's' : '' }} payant{{ $abo > 1 ? 's' : '' }}</p>@endif</td>
                    <td class="p-3 text-right">{{ number_format($info->n ?? 0) }}@if($info?->last_at)<p class="text-[11px] text-muted">dernière {{ \Illuminate\Support\Carbon::parse($info->last_at)->diffForHumans() }}</p>@endif</td>
                    <td class="p-3">
                        @if($p->is_banned)<span class="badge badge-danger">{{ __('Suspendue') }}</span>
                            @if($p->suspension_reason)<p class="text-[11px] text-muted mt-1" style="max-width:14rem">{{ $p->suspension_reason }}@if($p->suspended_at) · {{ $p->suspended_at->format('d/m/Y') }}@endif</p>@endif
                        @elseif($p->is_verified)<span class="badge badge-success">{{ __('Vérifiée') }}</span>
                        @elseif($p->is_published)<span class="badge badge-muted">{{ __('En ligne') }}</span>
                        @else<span class="badge badge-muted">{{ __('Hors ligne') }}</span>@endif
                        @if($nb)<a href="{{ route('admin.moderation.index') }}" class="badge badge-warning ml-1" title="{{ __('Signalements en attente') }}">{{ $nb }} signalement{{ $nb > 1 ? 's' : '' }}</a>@endif
                    </td>
                    <td class="p-3">
                        <div class="flex gap-1 flex-wrap">
                            @role('super-admin|admin')
                                @if(!$p->is_verified)
                                <button class="text-xs btn-ghost text-accent" onclick="if(confirm('Accorder le badge vérifié à « {{ e(addslashes($p->name)) }} » ?'))act('{{ route('admin.pages.verify', $p) }}','POST').then(()=>location.reload()).catch(()=>{})">{{ __('✓ Vérifier') }}</button>
                                @else
                                <button class="text-xs btn-ghost" onclick="const r=prompt('Motif du retrait du badge (facultatif) :','');if(r!==null)act('{{ route('admin.pages.unverify', $p) }}','POST',{reason:r}).then(()=>location.reload()).catch(()=>{})">{{ __('Retirer le badge') }}</button>
                                @endif
                            @endrole
                            @if($p->is_banned || ! $p->is_published)
                            <button class="text-xs btn-ghost" style="color:#16a34a"
                                onclick="act('{{ route('admin.pages.restore', $p) }}','POST').then(()=>location.reload()).catch(()=>{})">{{ __('Réactiver') }}</button>
                            @else
                            <button class="text-xs btn-ghost" style="color:#b45309"
                                onclick="const r=prompt('Motif de la suspension (obligatoire, communiqué au propriétaire) :','');if(r&&r.trim().length>=3)act('{{ route('admin.pages.suspend', $p) }}','POST',{reason:r.trim()}).then(()=>location.reload()).catch(()=>{})">{{ __('Suspendre') }}</button>
                            @endif
                            @role('super-admin|admin')
                            <button class="text-xs btn-ghost" style="color:#dc2626"
                                onclick="if(prompt('Suppression définitive de « {{ e(addslashes($p->name)) }} » : les abonnements payants en cours seront résiliés. Tapez SUPPRIMER pour confirmer.')==='SUPPRIMER')act('{{ route('admin.pages.destroy', $p) }}','DELETE').then(()=>location.reload()).catch(()=>{})">{{ __('Supprimer') }}</button>
                            @endrole
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-12 text-center text-muted">{{ __('Aucune page ne correspond.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $pages->links() }}</div>
</div>
@endsection
