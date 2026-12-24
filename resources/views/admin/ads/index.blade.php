@extends('layouts.app')
@section('title','Publicités et boosts')
@section('content')
@php
    $libelles = ['draft'=>__('Brouillon'),'pending_review'=>__('En attente'),'active'=>__('Active'),'paused'=>__('En pause'),'rejected'=>__('Rejetée'),'completed'=>__('Terminée'),'cancelled'=>__('Annulée')];
    $couleurs = ['pending_review'=>'badge-warning','active'=>'badge-success','rejected'=>'badge-danger'];
    $xof = fn ($n) => number_format((float) $n, 0, ',', ' ').' XOF';
    $objectifs = ['awareness'=>__('Notoriété'),'reach'=>__('Portée'),'traffic'=>__('Trafic'),'engagement'=>__('Interactions'),'video_views'=>__('Vues vidéo'),'leads'=>__('Prospects'),'conversions'=>__('Conversions'),'app_installs'=>__('Installations'),'messages'=>__('Messages')];
    $aud = fn ($a) => \App\Services\Ads\AudienceTargeting::summary(is_array($a) ? $a : (array) $a);
    $ctr = fn ($c, $i) => $i > 0 ? number_format($c / $i * 100, 2, ',', ' ').' %' : '—';
@endphp
<div class="max-w-6xl mx-auto px-4 py-6" x-data="adsAdmin()">
    <h1 class="text-2xl font-bold mb-4"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Publicités et boosts') }}</h1>

    <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-5 text-center">
        <a href="{{ route('admin.ads.index', ['status' => 'pending_review']) }}" class="card card-body {{ ($stats['pending_campaigns'] + $stats['pending_boosts']) > 0 ? 'ring-2 ring-amber-400' : '' }}"><p class="text-2xl font-bold text-amber-600">{{ $stats['pending_campaigns'] + $stats['pending_boosts'] }}</p><p class="text-xs text-muted">{{ __('à traiter') }}<br>({{ $stats['pending_campaigns'] }} {{ __('campagnes ·') }} {{ $stats['pending_boosts'] }} {{ __('boosts)') }}</p></a>
        <a href="{{ route('admin.ads.index', ['status' => 'active']) }}" class="card card-body"><p class="text-2xl font-bold text-green-600">{{ $stats['active_campaigns'] }}</p><p class="text-xs text-muted">{{ __('campagnes actives') }}</p></a>
        <a href="{{ route('admin.ads.index', ['status' => 'active']) }}" class="card card-body"><p class="text-2xl font-bold text-green-600">{{ $stats['active_boosts'] }}</p><p class="text-xs text-muted">{{ __('boosts actifs') }}</p></a>
        <div class="card card-body"><p class="text-2xl font-bold">{{ number_format($stats['spent_total'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF dépensés (total)') }}</p></div>
        <div class="card card-body"><p class="text-2xl font-bold">{{ number_format($stats['held'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF d\'avance retenus') }}<br>{{ __('(remboursés si refus)') }}</p></div>
    </div>

    <form method="GET" class="flex flex-wrap items-center gap-2 mb-5">
        <a href="{{ route('admin.ads.index') }}" class="px-3 py-1 rounded-full border text-sm {{ ! $status ? 'bg-primary text-white' : '' }}" style="border-color:var(--c-border)">{{ __('Tout') }}</a>
        @foreach($statuses as $k => $l)<a href="{{ route('admin.ads.index', ['status' => $k]) }}" class="px-3 py-1 rounded-full border text-sm {{ $status === $k ? 'bg-primary text-white' : '' }}" style="border-color:var(--c-border)">{{ __($l) }}</a>@endforeach
    </form>

    <h2 class="font-bold text-lg mb-3">{{ __('Campagnes publicitaires') }} <span class="text-muted font-normal text-sm">({{ $campaigns->total() }})</span></h2>
    <div class="space-y-3 mb-3">
    @forelse($campaigns as $c)
        @php $set = $c->adSets->first(); $ad = $set?->ads->first(); $m = $ad?->media[0] ?? null; $isVideo = $m && preg_match('/\.(mp4|webm)$/i', $m); $dest = $ad?->destination_url; $host = $dest ? parse_url($dest, PHP_URL_HOST) : null; @endphp
        <div class="card card-body" data-campaign="{{ $c->id }}">
            <div class="flex flex-wrap gap-4">
                <div class="w-full sm:w-44 flex-shrink-0">
                    @if($m)
                        @if($isVideo)<video src="{{ media_url($m) }}" class="w-full rounded-lg bg-black" style="aspect-ratio:16/10;object-fit:contain" controls preload="metadata"></video>
                        @else<img src="{{ media_url($m) }}" alt="{{ __('Visuel de l\'annonce') }}" class="w-full rounded-lg object-cover" style="aspect-ratio:16/10" loading="lazy">@endif
                    @else<div class="w-full rounded-lg bg-surface flex items-center justify-center text-xs text-muted" style="aspect-ratio:16/10">{{ __('Aucun visuel') }}</div>@endif
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold">{{ $c->name }}</p>
                        <span class="badge {{ $couleurs[$c->status] ?? 'badge-muted' }}">{{ $libelles[$c->status] ?? $c->status }}</span>
                        <span class="badge badge-muted">{{ $objectifs[$c->objective] ?? $c->objective }}</span>
                    </div>
                    <p class="text-xs text-muted">{{ __('par') }} <b>{{ $c->user?->full_name ?? '—' }}</b> · créée le {{ $c->created_at->format('d/m/Y H:i') }}</p>
                    @if($ad)
                    <div class="mt-2 p-2 rounded-lg bg-surface text-sm">
                        @if($ad->headline)<p class="font-semibold">{{ $ad->headline }}</p>@endif
                        @if($ad->body)<p class="text-muted whitespace-pre-line">{{ \Illuminate\Support\Str::limit($ad->body, 300) }}</p>@endif
                        <p class="text-xs mt-1">
                            @if($ad->cta_button)<span class="badge badge-muted">{{ $ad->cta_button }}</span>@endif
                            @if($dest)
                                Destination : <a href="{{ $dest }}" target="_blank" rel="noopener noreferrer nofollow" class="underline break-all">{{ $dest }}</a>
                                @if(! str_starts_with(strtolower($dest), 'https://'))<span class="badge badge-danger">{{ __('non sécurisé (http)') }}</span>@endif
                            @endif
                        </p>
                    </div>
                    @endif
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-1 text-xs mt-2">
                        <div><span class="text-muted">{{ __('Budget') }}</span> <b>{{ $xof($c->total_budget ?? $c->daily_budget) }}</b>@if($c->daily_budget) <span class="text-muted">({{ $xof($c->daily_budget) }}/j)</span>@endif</div>
                        <div><span class="text-muted">{{ __('Période') }}</span> <b>{{ $c->starts_at?->format('d/m/Y') ?? '—' }} → {{ $c->ends_at?->format('d/m/Y') ?? 'sans fin' }}</b></div>
                        <div><span class="text-muted">{{ __('Public') }}</span> <b>{{ $aud($set?->audience) }}</b></div>
                        <div><span class="text-muted">{{ __('Emplacements') }}</span> <b>{{ implode(', ', (array) ($set?->placements ?? [])) ?: 'fil' }}</b></div>
                        @if(in_array($c->status, ['active','paused','completed']))
                        <div><span class="text-muted">{{ __('Dépensé') }}</span> <b>{{ $xof($c->total_spent) }}</b></div>
                        <div><span class="text-muted">{{ __('Affichages') }}</span> <b>{{ number_format($c->impressions,0,',',' ') }}</b></div>
                        <div><span class="text-muted">{{ __('Clics') }}</span> <b>{{ number_format($c->clicks,0,',',' ') }}</b> ({{ $ctr($c->clicks, $c->impressions) }})</div>
                        @endif
                    </div>
                    @if($c->rejection_reason)<p class="text-xs mt-2" style="color:#b91c1c">Motif du refus : {{ $c->rejection_reason }}</p>@endif
                </div>
                @if($c->status === 'pending_review')
                <div class="flex sm:flex-col gap-2 sm:items-stretch">
                    <button class="btn-primary text-sm" @click="approve('ads', {{ $c->id }})">{{ __('Approuver') }}</button>
                    <button class="btn-ghost text-sm" style="color:#dc2626" @click="reject('ads', {{ $c->id }})">{{ __('Rejeter') }}</button>
                </div>
                @endif
            </div>
        </div>
    @empty
        <div class="card text-center py-10 text-muted">{{ __('Aucune campagne') }}{{ $status ? ' avec ce statut' : '' }}.</div>
    @endforelse
    </div>
    <div class="mb-8">{{ $campaigns->links() }}</div>

    <h2 class="font-bold text-lg mb-3">{{ __('Publications boostées') }} <span class="text-muted font-normal text-sm">({{ $boosts->total() }})</span></h2>
    <div class="space-y-3">
    @forelse($boosts as $b)
        @php $post = $b->post; $thumb = $post?->media->first(); @endphp
        <div class="card card-body" data-boost="{{ $b->id }}">
            <div class="flex flex-wrap gap-4">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <a class="font-semibold underline" href="{{ route('posts.show', $b->post_id) }}" target="_blank" rel="noopener">Publication #{{ $b->post_id }}</a>
                        <span class="badge {{ $couleurs[$b->status] ?? 'badge-muted' }}">{{ $libelles[$b->status] ?? $b->status }}</span>
                        @if($b->auto_approved)<span class="badge badge-muted">{{ __('approuvé automatiquement') }}</span>@endif
                    </div>
                    <p class="text-xs text-muted">{{ __('boost de') }} <b>{{ $b->user?->full_name ?? '—' }}</b> · {{ $b->created_at->format('d/m/Y H:i') }}@if($post && $post->user_id !== $b->user_id) · auteur : {{ $post->user?->full_name }}@endif</p>
                    @if($post)<blockquote class="text-sm my-2 p-2 rounded bg-surface whitespace-pre-line">{{ $post->content ? \Illuminate\Support\Str::limit($post->content, 280) : '(publication sans texte : '.($post->type ?? 'média').')' }}</blockquote>
                    @else<p class="text-sm text-muted my-2">{{ __('Publication supprimée.') }}</p>@endif
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-1 text-xs">
                        <div><span class="text-muted">{{ __('Budget') }}</span> <b>{{ $xof($b->budget) }}</b> · {{ $b->durationLabel() }}</div>
                        <div><span class="text-muted">{{ __('Public') }}</span> <b>{{ $aud($b->audience) }}</b></div>
                        @if($b->starts_at)<div><span class="text-muted">{{ __('Période') }}</span> <b>{{ $b->starts_at->format('d/m') }} → {{ $b->ends_at?->format('d/m/Y') }}</b></div>@endif
                        @if(in_array($b->status, ['active','paused','completed']))
                        <div><span class="text-muted">{{ __('Dépensé') }}</span> <b>{{ $xof($b->spent) }}</b></div>
                        <div><span class="text-muted">{{ __('Portée') }}</span> <b>{{ number_format($b->reach,0,',',' ') }}</b></div>
                        <div><span class="text-muted">{{ __('Affichages') }}</span> <b>{{ number_format($b->impressions,0,',',' ') }}</b></div>
                        <div><span class="text-muted">{{ __('Clics') }}</span> <b>{{ number_format($b->clicks,0,',',' ') }}</b> ({{ $ctr($b->clicks, $b->impressions) }})</div>
                        @endif
                    </div>
                    {{-- Suivi de l'argent : où est passé chaque franc de ce boost --}}
                    <div class="mt-2 pt-2 border-t text-xs grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-1" style="border-color:var(--c-border)">
                        <div><span class="text-muted">{{ __('Retenu au départ') }}</span> <b>{{ $xof($b->budget_held) }}</b></div>
                        <div><span class="text-muted">{{ __('Recette inscrite') }}</span> <b>{{ $xof($b->revenue_booked) }}</b></div>
                        <div><span class="text-muted">{{ $b->refunded_at ? 'Rendu' : 'À rendre si arrêt' }}</span> <b>{{ $xof(max(0, (float) $b->budget_held - (float) $b->spent)) }}</b>@if($b->refunded_at) <span class="text-muted">le {{ $b->refunded_at->format('d/m/Y') }}</span>@endif</div>
                        <div class="md:col-span-1 col-span-2"><span class="text-muted">{{ __('Références') }}</span> <code>ADHOLD-B{{ $b->id }}</code>@if($b->refunded_at) · <code>ADREFUND-B{{ $b->id }}</code>@endif</div>
                    </div>
                    @if($b->rejection_reason)<p class="text-xs mt-2" style="color:#b91c1c">Motif : {{ $b->rejection_reason }}</p>@endif
                </div>
                <div class="flex sm:flex-col gap-2 sm:items-stretch">
                    @if($b->status === 'pending_review')
                    <button class="btn-primary text-sm" @click="approve('boosts', {{ $b->id }})">{{ __('Approuver') }}</button>
                    <button class="btn-ghost text-sm" style="color:#dc2626" @click="reject('boosts', {{ $b->id }})">{{ __('Rejeter') }}</button>
                    @elseif(in_array($b->status, ['active','paused']))
                    <button class="btn-ghost text-sm" style="color:#dc2626" @click="stop({{ $b->id }})"><x-icon name="stop" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ __('Arrêter') }}</button>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="card text-center py-10 text-muted">{{ __('Aucun boost') }}{{ $status ? ' avec ce statut' : '' }}.</div>
    @endforelse
    </div>
    <div class="mt-4">{{ $boosts->links() }}</div>
</div>
@push('scripts')
<script>
function adsAdmin(){
    const go = async (url, body) => { try { await window.act(url, 'POST', body || null); location.reload(); } catch (e) {} };
    return {
        approve(kind, id){ if (confirm('Approuver ? La diffusion démarre aussitôt et l\'annonceur est prévenu.')) go(`/admin/${kind}/${id}/approve`); },
        reject(kind, id){ const r = prompt('Motif du refus (communiqué à l\'annonceur, le budget est remboursé) :'); if (r && r.trim()) go(`/admin/${kind}/${id}/reject`, {reason: r.trim()}); },
        stop(id){ const r = prompt('Motif de l\'arrêt (le reliquat est remboursé) :'); if (r && r.trim()) go(`/admin/boosts/${id}/stop`, {reason: r.trim()}); },
    };
}
</script>
@endpush
@endsection
