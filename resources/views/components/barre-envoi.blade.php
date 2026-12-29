@props(['etat'])
{{-- Avancement de l'envoi : préparation de la vidéo, envoi, publication. --}}
<template x-if="{{ $etat }}">
    <div class="w-full mb-2" data-progression>
        <div class="flex justify-between gap-2 text-xs text-muted mb-1">
            <span x-text="window.attasaEnvoi.libelleEtape({{ $etat }}.etape)"></span>
            <span class="font-semibold tabular-nums" x-text="{{ $etat }}.pct + ' %'"></span>
        </div>
        <div class="barre-envoi" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="{{ $etat }}.pct"><i :style="'width:' + {{ $etat }}.pct + '%'"></i></div>
    </div>
</template>
