{{-- Choix de la couleur de l'interface : toutes les couleurs de config/themes.php, en clair ou en sombre.
     Utilisé dans le menu mobile, le menu palette de la barre du haut et Paramètres > Apparence. --}}
@php
    $themes = config('themes.themes');
    $light  = array_filter($themes, fn ($t) => ! $t['dark']);
    $dark   = array_filter($themes, fn ($t) => $t['dark']);
@endphp
<div class="theme-picker space-y-3" x-data>
    @foreach([['Clair', $light], ['Sombre', $dark]] as [$title, $group])
    <div>
        <p class="text-xs text-muted mb-1.5 font-semibold uppercase tracking-wide">{{ $title }}</p>
        <div class="flex flex-wrap gap-2.5">
            @foreach($group as $key => $t)
            <button type="button" @click="$store.theme.toggle('{{ $key }}')"
                    class="theme-swatch {{ $t['dark'] ? 'theme-swatch-dark' : '' }}"
                    :class="$store.theme.current==='{{ $key }}' ? 'is-active' : ''"
                    :aria-pressed="$store.theme.current==='{{ $key }}'"
                    aria-label="Thème {{ mb_strtolower($t['label']) }}" title="{{ $t['label'] }}"
                    data-theme-choice="{{ $key }}"
                    style="--swatch: {{ $t['color'] }}"></button>
            @endforeach
        </div>
    </div>
    @endforeach
</div>
