{{-- Mes enregistrements de lives : $mine. Rien n'est visible par les autres tant que je ne rediffuse pas. --}}
@if($mine->count())
<div class="card card-body mb-4" data-my-replays x-data="{ tout: false }">
    <div class="font-semibold">{{ __('Mes enregistrements') }}</div>
    <p class="text-muted text-xs mb-1">{{ __('Vous seul les voyez tant que vous ne les rediffusez pas.') }}@if((int) config('live.replay.retention_days') > 0) {{ __('Conservés :n jours après le live.', ['n' => (int) config('live.replay.retention_days')]) }}@endif</p>
    @foreach($mine as $m)
    @php $pret = $m->hasReplay(); $duree = (int) $m->replay_duration; @endphp
    <div @if($loop->index >= 3) x-show="tout" x-cloak @endif>
    <div class="py-3 border-t" style="border-color:var(--c-border)" data-my-replay="{{ $m->id }}"
         x-data="{ publie: @js((bool) $m->replay_public), parti: false, busy: false,
            async publier() { this.busy = true; try { const d = await window.act('{{ route('lives.replay.update', $m) }}', 'PATCH', { publish: !this.publie }); this.publie = d.publish; } catch {} this.busy = false; },
            async supprimer() { if (!window.confirm(trad('Supprimer définitivement cet enregistrement ? Il sera impossible de le récupérer.'))) return; try { await window.act('{{ route('lives.replay.destroy', $m) }}', 'DELETE'); this.parti = true; } catch {} } }"
         x-show="!parti">
        <a href="{{ route('lives.replay', $m) }}" class="block">
            <b class="block truncate">{{ $m->title ?: 'Live de '.auth()->user()->first_name }}</b>
            <small class="text-muted">{{ $m->ended_at?->translatedFormat('j F Y à H:i') }}@if($pret) · {{ gmdate($duree >= 3600 ? 'G:i:s' : 'i:s', $duree) }}@else · {{ __('en préparation…') }}@endif @if($fin = $m->replayExpiresAt()) · {{ __('effacé le :date', ['date' => $fin->translatedFormat('j F')]) }}@endif ·
                <span class="font-semibold" x-text="publie ? trad('Rediffusé') : trad('Privé')"></span></small>
        </a>
        <div class="flex flex-wrap gap-2 mt-2">
            <button type="button" class="btn btn-sm" :class="publie ? 'btn-ghost' : 'btn-primary'" :disabled="busy" @click="publier()" x-text="publie ? trad('Ne plus rediffuser') : trad('Rediffuser')" data-my-publish></button>
            @if($pret)<a href="{{ route('lives.replay.download', $m) }}" class="btn btn-ghost btn-sm" data-no-progress download><x-icon name="download" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Télécharger') }}</a>@endif
            <button type="button" class="btn btn-ghost btn-sm" style="color:#dc2626" @click="supprimer()" data-my-delete>{{ __('Supprimer') }}</button>
        </div>
    </div>
    </div>
    @endforeach
    @if($mine->count() > 3)
    <button type="button" class="btn btn-ghost btn-sm self-start mt-1" x-show="!tout" @click="tout = true" data-my-more>{{ __('Voir mes :n enregistrements', ['n' => $mine->count()]) }}</button>
    @endif
</div>
@endif
