@extends('layouts.app')
@section('title','Modération')
@section('content')
@php $actions = ['dismiss'=>__('Rejeté'),'warn'=>__('Avertissement'),'restrict'=>__('Réservé aux adultes'),'remove'=>__('Contenu retiré'),'suspend'=>__('Compte suspendu')]; @endphp
<div class="max-w-5xl mx-auto px-4 py-6" x-data="moderation()">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="flag" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Modération') }}</h1>
    <form method="GET" class="card card-body mb-4 flex flex-wrap gap-3">
        <select name="status" class="input-field w-40">
            @foreach(['pending'=>'En attente','resolved'=>'Résolus','dismissed'=>'Rejetés'] as $k=>$l)<option value="{{ $k }}" @selected(request('status','pending')===$k)>{{ __($l) }}</option>@endforeach
        </select>
        <select name="reason" class="input-field w-48"><option value="">{{ __('Tous les motifs') }}</option>@foreach($reasons as $k=>$l)<option value="{{ $k }}" @selected(request('reason')===$k)>{{ __($l) }}</option>@endforeach</select>
        <select name="type" class="input-field w-44"><option value="">{{ __('Tous les contenus') }}</option>@foreach(['Post'=>'Publications','Comment'=>'Commentaires','User'=>'Profils','Page'=>'Pages','Group'=>'Groupes','Event'=>'Événements','MarketplaceListing'=>'Annonces','Message'=>'Messages','Job'=>'Emplois'] as $k=>$l)<option value="{{ $k }}" @selected(request('type')===$k)>{{ __($l) }}</option>@endforeach</select>
        <button type="submit" class="btn-primary">{{ __('Filtrer') }}</button>
    </form>
    <div class="space-y-3">
        @forelse($reports as $report)
        @php $d = $moderation->describe($report); $n = $counts[$report->reportable_type.'#'.$report->reportable_id] ?? 1; @endphp
        <div class="card card-body" data-report="{{ $report->id }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 flex-1">
                    <p class="text-sm"><strong>{{ $d['label'] }} #{{ $report->reportable_id }}</strong>
                        <span class="badge">{{ $reasons[$report->reason] ?? $report->reason }}</span>
                        @if($n > 1 && $report->status === 'pending')<span class="badge" style="background:#ef4444">{{ $n }} {{ __('signalements') }}</span>@endif
                        @if($d['trashed'])<span class="badge badge-muted">{{ __('retiré') }}</span>@endif
                    </p>
                    @if($d['url'] && ! $d['trashed'])<a href="{{ $d['url'] }}" target="_blank" rel="noopener" class="text-xs underline inline-flex items-center gap-1"><x-icon name="eye" class="w-3.5 h-3.5" /> {{ __('Voir le contenu dans le site') }}</a>@endif
                    @if($d['excerpt'])<blockquote class="text-sm my-2 p-2 rounded bg-surface whitespace-pre-line">{{ $d['excerpt'] }}</blockquote>
                    @elseif($d['missing'])<p class="text-sm text-muted my-1">{{ __('Contenu introuvable (supprimé).') }}</p>@endif
                    <p class="text-xs text-muted">Signalé par {{ $report->reporter?->full_name }} · {{ $report->created_at->diffForHumans() }}
                        @if($d['owner']) · auteur : <b>{{ $d['owner']->full_name }}</b> ({{ $d['owner']->warnings()->count() }} avertissement(s))@endif</p>
                    @if($report->description)<p class="text-xs text-muted mt-1">« {{ $report->description }} »</p>@endif
                </div>
                <div class="flex flex-col items-end gap-2">
                    @if($report->status === 'pending')
                    <div class="flex flex-wrap gap-2 justify-end">
                        <button x-on:click="act({{ $report->id }}, 'dismiss')" class="text-xs btn-ghost" data-action="dismiss">{{ __('Rejeter') }}</button>
                        <button x-on:click="act({{ $report->id }}, 'warn')" class="text-xs btn-ghost text-yellow-600" data-action="warn">{{ __('Avertir') }}</button>
                        @if($report->reportable_type === \App\Models\Post::class)
                        <button x-on:click="act({{ $report->id }}, 'restrict')" class="text-xs btn-ghost" data-action="restrict">{{ __('Réserver aux adultes') }}</button>
                        @endif
                        <button x-on:click="act({{ $report->id }}, 'remove')" class="text-xs btn-ghost text-red-600" data-action="remove">{{ __('Retirer') }}</button>
                        <button x-on:click="act({{ $report->id }}, 'suspend')" class="text-xs btn-ghost text-red-600" data-action="suspend">{{ __('Suspendre l\'auteur') }}</button>
                    </div>
                    @else
                    <span class="px-2 py-1 text-xs rounded-full {{ $report->status==='resolved'?'bg-green-100 text-green-800':'bg-surface text-muted' }}">{{ $actions[$report->action_taken] ?? ucfirst($report->status) }}</span>
                    @if($report->reviewer)<span class="text-xs text-muted">par {{ $report->reviewer->full_name }} · {{ $report->reviewed_at?->diffForHumans() }}</span>@endif
                    @if($report->admin_note)<span class="text-xs text-muted">« {{ $report->admin_note }} »</span>@endif
                    @endif
                </div>
            </div>
        </div>
        @empty
        <div class="card text-center py-10 text-muted">{{ __('Aucun signalement.') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $reports->links() }}</div>
</div>
@push('scripts')
<script>
function moderation(){
    return {
        async act(id, action){
            const body = {action};
            if (action === 'restrict' && !confirm("Réserver cette publication aux adultes ? Elle reste en ligne mais disparaît du fil public, de la recherche et des hashtags.")) return;
            if (action === 'remove' && !confirm('Retirer le contenu signalé ? L\'auteur pourra contester.')) return;
            if (action !== 'dismiss') { const n = prompt('Note interne / motif communiqué (optionnel) :', ''); if (n === null) return; body.note = n || null; }
            if (action === 'suspend') { const d = prompt('Durée de la suspension en jours (0 = définitive, administrateurs seulement) :', '7'); if (d === null) return; body.days = Number(d); }
            await window.act(`/admin/reports/${id}/resolve`, 'POST', body);
            location.reload();
        },
    };
}
</script>
@endpush
@endsection
