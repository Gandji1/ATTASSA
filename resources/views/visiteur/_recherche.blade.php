{{-- Barre de recherche du visiteur --}}
<form method="GET" action="{{ route('visiteur.search') }}" role="search" class="flex gap-2">
    <div class="relative flex-1">
        <svg class="w-5 h-5 absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="M21 21l-4.35-4.35"/></svg>
        <input type="search" name="q" value="{{ $q ?? '' }}" maxlength="100" class="input w-full" style="padding-left:2.5rem" placeholder="{{ __('Rechercher un mot-clé, une personne, un produit…') }}" aria-label="{{ __('Rechercher') }}">
    </div>
    <button class="btn btn-primary">{{ __('Chercher') }}</button>
</form>
