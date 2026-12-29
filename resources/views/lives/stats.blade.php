{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Statistiques de mes lives')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <a href="{{ route('lives.index') }}" class="text-sm text-primary">{{ __('← Lives') }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-5">{{ __('Statistiques de mes lives') }}</h1>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-6">
        @foreach([
            ['Lives diffusés', number_format($totaux['lives'])],
            ['Spectateurs cumulés', number_format($totaux['vues'])],
            ['Pic de spectateurs', number_format($totaux['pic'])],
            ['Réactions', number_format($totaux['reactions'])],
            ['Badges reçus', number_format($totaux['badges'], 0, ',', ' ').' XOF'],
        ] as [$label, $valeur])
        <div class="card card-body text-center">
            <div class="text-2xl font-black text-primary">{{ $valeur }}</div>
            <div class="text-xs text-muted mt-1">{{ $label }}</div>
        </div>
        @endforeach
    </div>

    <div class="card card-flush scroll" style="overflow-x:auto">
        <table class="w-full text-sm">
            <thead><tr style="border-bottom:1px solid var(--c-border)">
                <th class="text-left p-3">{{ __('Live') }}</th>
                <th class="text-left p-3">{{ __('Date') }}</th>
                <th class="text-right p-3">{{ __('Spectateurs') }}</th>
                <th class="text-right p-3">{{ __('Pic') }}</th>
                <th class="text-right p-3">{{ __('Messages') }}</th>
                <th class="text-left p-3">{{ __('État') }}</th>
                <th class="text-left p-3">{{ __('Rediffusion') }}</th>
            </tr></thead>
            <tbody>
            @forelse($lives as $live)
                <tr style="border-bottom:1px solid var(--c-border)">
                    <td class="p-3"><a href="{{ route('lives.show', $live) }}" class="font-semibold">{{ $live->title ?: 'Live #'.$live->id }}</a></td>
                    <td class="p-3 text-muted whitespace-nowrap">{{ ($live->started_at ?? $live->created_at)->format('d/m/Y H:i') }}</td>
                    <td class="p-3 text-right">{{ number_format($live->total_viewers) }}</td>
                    <td class="p-3 text-right">{{ number_format($live->peak_viewers) }}</td>
                    <td class="p-3 text-right">{{ number_format($live->messages_count) }}</td>
                    <td class="p-3"><span class="badge {{ $live->status === 'live' ? 'badge-danger' : 'badge-muted' }}">
                        {{ ['live'=>'En direct','ended'=>'Terminé','scheduled'=>'Programmé'][$live->status] ?? $live->status }}</span></td>
                    <td class="p-3 whitespace-nowrap">
                        @if($live->hasReplay())<a href="{{ route('lives.replay', $live) }}" class="text-primary font-semibold">Voir · {{ number_format($live->replay_views) }} vue{{ $live->replay_views > 1 ? 's' : '' }}</a>
                            <span class="block text-xs text-muted">{{ $live->replay_public ? __('Rediffusé') : __('Privé') }}</span>
                            <span class="block text-xs text-muted">{{ \App\Services\WatchTimeService::humain(app(\App\Services\WatchTimeService::class)->forLive($live->id)['seconds']) }} {{ __('de visionnage') }}</span>
                        @elseif(in_array($live->replay_status, ['recording', 'processing'], true))<span class="text-muted">{{ __('En préparation…') }}</span>
                        @elseif($live->replay_status === 'failed')<span class="text-muted">{{ __('Échec de l\'assemblage') }}</span>
                        @elseif(in_array($live->replay_status, ['deleted', 'expired'], true))<span class="text-muted">{{ $live->replay_status === 'deleted' ? 'Supprimée' : 'Expirée' }}</span>
                        @else<span class="text-muted">—</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="p-10 text-center text-muted">{{ __('Vous n\'avez encore diffusé aucun live.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $lives->links() }}</div>
</div>
@endsection
