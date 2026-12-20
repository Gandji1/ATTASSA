{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Modération des publicités')
@section('content')
@php
    $libelles = ['draft'=>'Brouillon','pending_review'=>'En attente','active'=>'Active','paused'=>'En pause','rejected'=>'Rejetée','completed'=>'Terminée','cancelled'=>'Annulée'];
    $couleurs = ['pending_review'=>'badge-warning','active'=>'badge-success','rejected'=>'badge-danger'];
@endphp
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Modération des publicités</h1>

    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-3">Campagne</th>
                <th class="text-left p-3">Annonceur</th>
                <th class="text-left p-3">Objectif</th>
                <th class="text-right p-3">Budget</th>
                <th class="text-left p-3">Statut</th>
                <th class="text-left p-3">Actions</th>
            </tr></thead>
            <tbody class="divide-y" style="--tw-divide-color:var(--c-border)">
            @forelse($campaigns as $c)
                <tr class="hover:bg-surface transition">
                    <td class="p-3">
                        <p class="font-semibold">{{ $c->name }}</p>
                        <p class="text-xs text-muted">créée le {{ $c->created_at->format('d/m/Y') }}</p>
                    </td>
                    <td class="p-3">{{ $c->user?->full_name }}</td>
                    <td class="p-3 text-muted">{{ $c->objective }}</td>
                    <td class="p-3 text-right whitespace-nowrap">
                        {{ number_format($c->total_budget ?? $c->daily_budget, 0, ',', ' ') }} XOF
                        @if($c->daily_budget)<span class="text-xs text-muted block">{{ number_format($c->daily_budget, 0, ',', ' ') }}/jour</span>@endif
                    </td>
                    <td class="p-3">
                        <span class="badge {{ $couleurs[$c->status] ?? 'badge-muted' }}">{{ $libelles[$c->status] ?? $c->status }}</span>
                        @if($c->rejection_reason)<p class="text-xs text-muted mt-1">{{ $c->rejection_reason }}</p>@endif
                    </td>
                    <td class="p-3">
                        <div class="flex gap-1">
                            @if($c->status === 'pending_review')
                            <button class="text-xs btn-ghost" style="color:#16a34a"
                                onclick="act('/admin/ads/{{ $c->id }}/approve','POST').then(()=>location.reload()).catch(()=>{})">✓ Approuver</button>
                            @endif
                            @if($c->status === 'pending_review')
                            <button class="text-xs btn-ghost" style="color:#dc2626"
                                onclick="const r=prompt('Motif du rejet :');if(r)act('/admin/ads/{{ $c->id }}/reject','POST',{reason:r}).then(()=>location.reload()).catch(()=>{})">✕ Rejeter</button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-12 text-center text-muted">Aucune campagne publicitaire.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $campaigns->links() }}</div>

    <div class="card overflow-x-auto mt-8">
        <h3 class="font-bold mb-4">Publications boostées</h3>
        <table class="w-full text-sm"><tbody>
        @forelse($boosts as $b)
            <tr class="border-b" style="border-color:var(--c-border)">
                <td class="p-3"><a class="underline" href="{{ route('posts.show', $b->post_id) }}" target="_blank">Publication #{{ $b->post_id }}</a><p class="text-xs text-muted">{{ $b->user?->full_name }}</p></td>
                <td class="p-3 text-right">{{ number_format($b->budget,0,',',' ') }} XOF · {{ $b->duration_days }} j</td>
                <td class="p-3"><span class="badge {{ $couleurs[$b->status] ?? 'badge-muted' }}">{{ $libelles[$b->status] ?? $b->status }}</span></td>
                <td class="p-3">
                    @if($b->status === 'pending_review')
                    <button class="text-xs btn-ghost" style="color:#16a34a" onclick="act('/admin/boosts/{{ $b->id }}/approve','POST').then(()=>location.reload()).catch(()=>{})">✓ Approuver</button>
                    <button class="text-xs btn-ghost" style="color:#dc2626" onclick="const r=prompt('Motif du rejet :');if(r)act('/admin/boosts/{{ $b->id }}/reject','POST',{reason:r}).then(()=>location.reload()).catch(()=>{})">✕ Rejeter</button>
                    @elseif(in_array($b->status, ['active','paused']))
                    <button class="text-xs btn-ghost" style="color:#dc2626" onclick="const r=prompt('Motif de l\'arrêt (le reliquat est remboursé) :');if(r)act('/admin/boosts/{{ $b->id }}/stop','POST',{reason:r}).then(()=>location.reload()).catch(()=>{})">⏹ Arrêter</button>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td class="p-6 text-center text-muted">Aucun boost.</td></tr>
        @endforelse
        </tbody></table>
    </div>
</div>
@endsection
