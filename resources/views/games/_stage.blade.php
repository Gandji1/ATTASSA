{{-- Scène de jeu plein écran (canevas) + écran de résultat. Attend $game (race|football) ; piloté par arcadeStage() --}}
<div x-show="playing" x-cloak class="fixed inset-0 z-[100] bg-black" data-arcade-stage @keydown.escape.window="if(playing) quit()">
    <canvas x-ref="cv" class="w-full h-full block" style="touch-action:none;user-select:none;-webkit-user-select:none" aria-label="{{ __('Zone de jeu') }}"></canvas>
    <div class="absolute top-2 left-2 flex gap-2" style="padding-top:env(safe-area-inset-top)">
        <button type="button" class="px-3 py-1.5 rounded-full bg-black/55 text-white text-sm font-semibold" @click="quit()" data-arcade-quit>{{ __('✕ Quitter') }}</button>
        <button type="button" class="px-3 py-1.5 rounded-full bg-black/55 text-white text-sm" @click="toggleSound()" aria-label="{{ __('Son') }}"><span x-show="!muted"><x-icon name="volume" class="w-4 h-4" /></span><span x-show="muted" x-cloak><x-icon name="volume-off" class="w-4 h-4" /></span></button>
    </div>
    <p class="hidden md:block absolute bottom-2 inset-x-0 text-center text-xs text-white/70 pointer-events-none">
        @if($game === 'race') ← → tourner · ↑ accélérer · ↓ ou Espace freiner
        @else Flèches ou WASD : courir · Espace : tirer (maintenir = tir plus fort) · Maj : sprint · E : changer de joueur @endif
    </p>

    {{-- Résultat --}}
    <div x-show="ended" x-cloak class="absolute inset-0 flex items-center justify-center p-4" style="background:rgba(0,0,0,.65)" data-arcade-result>
        <div class="card card-body text-center max-w-sm w-full">
            <div class="text-5xl mb-2" x-text="result?.icon"></div>
            <h2 class="text-2xl font-bold mb-1" x-text="result?.title"></h2>
            <p class="text-muted mb-1" x-text="result?.line"></p>
            <p class="text-sm mb-4" x-show="official" x-text="official"></p>
            <div class="flex gap-2 justify-center flex-wrap">
                <button type="button" class="btn-primary" x-show="mode === 'solo'" @click="again()">{{ __('↻ Rejouer') }}</button>
                <a :href="backUrl" class="btn-ghost">{{ __('Retour aux jeux') }}</a>
            </div>
        </div>
    </div>
    <p x-show="err" x-cloak class="absolute top-16 inset-x-4 text-center bg-red-600 text-white text-sm rounded-xl p-3" x-text="err"></p>
</div>
