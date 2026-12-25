@extends('layouts.app')
@section('title','Annonces système')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6" x-data="announcements()">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Annonces système') }}</h1>
    <div class="card card-body mb-6">
        <h2 class="font-bold mb-3">{{ __('Nouvelle annonce') }}</h2>
        {{-- Résumé : ce qui s'affiche vraiment en ce moment, et pourquoi le reste ne s'affiche pas --}}
        <div class="alert {{ $enCours ? 'alert-success' : 'alert-warning' }} mb-4">
            <div>
                @if($enCours)
                    <b>{{ trans_choice(':count annonce visible en ce moment|:count annonces visibles en ce moment', $enCours, ['count' => $enCours]) }}</b>
                    — {{ __('en bandeau en haut de l\'écran pour tous les membres') }}@if($epinglees), {{ trans_choice('dont :count épinglée en première publication du fil|dont :count épinglées en première publication du fil', $epinglees, ['count' => $epinglees]) }}@endif.
                @else
                    <b>{{ __('Aucune annonce ne s\'affiche en ce moment.') }}</b>
                @endif
                @if($aVenir || $terminees || $eteintes)
                <div class="text-sm mt-1">
                    @if($aVenir){{ trans_choice(':count programmée pour plus tard|:count programmées pour plus tard', $aVenir, ['count' => $aVenir]) }}. @endif
                    @if($terminees){{ trans_choice(':count dont la date de fin est passée|:count dont la date de fin est passée', $terminees, ['count' => $terminees]) }}. @endif
                    @if($eteintes){{ trans_choice(':count désactivée|:count désactivées', $eteintes, ['count' => $eteintes]) }}. @endif
                </div>
                @endif
            </div>
        </div>

        <form class="space-y-3" x-on:submit.prevent="create($el)">
            <input name="title" class="input-field w-full" placeholder="{{ __('Titre') }}" maxlength="100" required>
            <textarea name="content" rows="3" class="input-field w-full" placeholder="{{ __('Message adressé à tous les membres') }}" maxlength="1000" required></textarea>
            <div class="grid grid-cols-3 gap-3">
                <select name="type" class="input-field">@foreach($types as $k=>$l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
                <input type="datetime-local" name="starts_at" class="input-field" title="{{ __('Début (optionnel)') }}">
                <input type="datetime-local" name="ends_at" class="input-field" title="{{ __('Fin (optionnel)') }}">
            </div>

            {{-- Photos et vidéos : féliciter le meilleur membre du mois, mettre un contenu en avant… --}}
            <label class="block">
                <span class="text-sm font-medium">{{ __('Photos et vidéos (facultatif)') }}</span>
                <input type="file" name="media[]" accept="image/*,video/*" multiple class="input-field w-full mt-1"
                       x-on:change="fichiers = Array.from($event.target.files).map(f => f.name); if (fichiers.length) epingler = true">
                <span class="text-xs text-muted">{{ __('Jusqu\'à :n fichiers. Avec une photo ou une vidéo, l\'annonce paraît aussi comme première publication du fil.', ['n' => \App\Services\MediaService::limits()['files']]) }}</span>
            </label>
            <template x-if="fichiers.length"><p class="text-xs text-muted" x-text="fichiers.join(' · ')"></p></template>

            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="pin_in_feed" value="1" x-model="epingler" class="mt-1">
                <span>
                    <b>{{ __('Épingler en première publication du fil') }}</b><br>
                    <span class="text-xs text-muted">{{ __('L\'annonce devient la première publication de tout le monde et le reste pendant toute la période programmée : chacun peut réagir, commenter et partager. Le bandeau en haut de l\'écran, lui, s\'affiche dans tous les cas.') }}</span>
                </span>
            </label>

            <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
            <button class="btn-primary" x-bind:disabled="envoi" x-text="envoi ? @js(__('Envoi en cours…')) : @js(__('Diffuser'))">{{ __('Diffuser') }}</button>
        </form>
    </div>
    <div class="space-y-3">
        @forelse($announcements as $a)
        <div class="card card-body flex flex-wrap items-center gap-3">
            <div class="flex-1 min-w-0">
                <p class="font-semibold">{{ $a->title }} <span class="badge badge-muted">{{ $types[$a->type] ?? $a->type }}</span>
                    @if($a->is_active && (!$a->ends_at || $a->ends_at->isFuture()) && (!$a->starts_at || $a->starts_at->isPast()))<span class="badge badge-success">{{ __('En ligne') }}</span>@else<span class="badge badge-muted">{{ __('Inactive') }}</span>@endif</p>
                <p class="text-sm text-muted">{{ $a->content }}</p>
                <p class="text-xs text-muted">{{ $a->creator?->full_name }} · {{ $a->created_at->diffForHumans() }}@if($a->ends_at) · jusqu'au {{ $a->ends_at->format('d/m/Y H:i') }}@endif</p>
                @php
                    $etat = ! $a->is_active ? __('Désactivée')
                        : (($a->starts_at && $a->starts_at->isFuture()) ? __('Programmée pour le :date', ['date' => $a->starts_at->format('d/m/Y H:i')])
                        : (($a->ends_at && $a->ends_at->isPast()) ? __('Terminée le :date', ['date' => $a->ends_at->format('d/m/Y H:i')])
                        : __('Visible en ce moment')));
                    $enCours = $a->is_active && ! ($a->starts_at && $a->starts_at->isFuture()) && ! ($a->ends_at && $a->ends_at->isPast());
                @endphp
                <p class="text-xs mt-1">
                    <span class="badge {{ $enCours ? 'badge-success' : 'badge-muted' }}">{{ $etat }}</span>
                    @if($a->pin_in_feed)
                        <span class="badge badge-info">{{ __('Première publication du fil') }}</span>
                        @if($a->feedPost)
                            <a href="/posts/{{ $a->feedPost->id }}" class="text-primary hover:underline">{{ __('voir la publication') }}</a>
                        @else
                            <span class="text-muted">{{ __('publication créée à la première ouverture du fil') }}</span>
                        @endif
                    @else
                        <span class="text-muted">{{ __('Bandeau en haut de l\'écran') }}</span>
                    @endif
                </p>
                @if($a->feedPost && $a->feedPost->media->count())
                <div class="flex gap-1.5 mt-2">
                    @foreach($a->feedPost->media->take(6) as $m)
                    <span class="w-14 h-14 rounded-lg overflow-hidden bg-surface flex items-center justify-center">
                        @if($m->type === 'image')<img src="{{ $m->thumbnail_url ?: $m->url }}" alt="" class="w-full h-full object-cover" loading="lazy">
                        @elseif($m->type === 'video' && $m->thumbnail_url)<img src="{{ $m->thumbnail_url }}" alt="" class="w-full h-full object-cover" loading="lazy">
                        @else<x-icon name="{{ $m->type === 'video' ? 'play' : 'image' }}" class="w-6 h-6 text-muted" />@endif
                    </span>
                    @endforeach
                </div>
                @endif
            </div>
            <button class="btn btn-ghost btn-sm" x-on:click="toggle({{ $a->id }}, {{ $a->is_active ? 'false' : 'true' }})">{{ $a->is_active ? 'Désactiver' : 'Activer' }}</button>
            <button class="btn btn-ghost btn-sm" x-on:click="epingle({{ $a->id }}, {{ $a->pin_in_feed ? 'false' : 'true' }})">{{ $a->pin_in_feed ? __('Ne plus épingler') : __('Épingler dans le fil') }}</button>
            @if($a->dismissals_count)
            <button class="btn btn-ghost btn-sm" x-on:click="reafficher({{ $a->id }})" title="{{ __('Remettre le bandeau sous les yeux de ceux qui l\'avaient masqué') }}">{{ __('Réafficher (:n masquée)', ['n' => $a->dismissals_count]) }}</button>
            @endif
            <button class="btn btn-danger btn-sm" x-on:click="remove({{ $a->id }})">{{ __('Supprimer') }}</button>
        </div>
        @empty
        <div class="card text-center py-10 text-muted">{{ __('Aucune annonce.') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $announcements->links() }}</div>
</div>
@push('scripts')
<script>
function announcements(){
    return {err:'', envoi:false, epingler:false, fichiers:[],
        // Envoi en FormData : une annonce peut porter des photos et des vidéos
        async create(form){
            this.err=''; this.envoi=true;
            const fd = new FormData(form);
            for (const [k, v] of [...fd.entries()]) { if (v === '') fd.delete(k); }
            try {
                const r = await fetch('{{ route('admin.announcements.store') }}', { method:'POST', body: fd,
                    headers: { 'X-CSRF-TOKEN': window.csrfToken, Accept: 'application/json' } });
                const j = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(j.message || Object.values(j.errors || {}).flat()[0] || 'Envoi impossible');
                if (j.avertissement) { alert(j.avertissement); }
                location.reload();
            } catch(e){ this.err = e.message; this.envoi = false; }
        },
        async toggle(id, v){ await window.act(`/admin/announcements/${id}`,'PUT',{is_active:v}); location.reload(); },
        async epingle(id, v){ await window.act(`/admin/announcements/${id}`,'PUT',{pin_in_feed:v}); location.reload(); },
        async reafficher(id){ await window.act(`/admin/announcements/${id}/reafficher`,'POST'); location.reload(); },
        async remove(id){ if(!confirm('Supprimer cette annonce ?')) return; await window.act(`/admin/announcements/${id}`,'DELETE'); location.reload(); },
    };
}
</script>
@endpush
@endsection
