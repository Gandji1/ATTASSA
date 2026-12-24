{{-- En-tête réduit des sous-pages du profil : retour au profil + onglets --}}
<div class="card card-body mb-4">
    <a href="{{ route('profile.show', $profile->username ?? $profile->id) }}" class="flex items-center gap-3">
        <img src="{{ $profile->avatar_url }}" alt="" class="avatar avatar-lg">
        <div class="min-w-0"><p class="font-bold text-lg truncate">{{ $profile->full_name }}@if($profile->is_verified) <span class="text-accent">✓</span>@endif</p><p class="text-xs text-muted">{{ __('Voir le profil') }}</p></div>
    </a>
    @include('profile._tabs')
</div>
