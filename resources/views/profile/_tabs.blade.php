@php $ident = $profile->username ?? $profile->id; @endphp
{{-- Onglets du profil : Publications, Vidéos (vidéos, reels, lives enregistrés), Photos, Audios, À propos, Amis --}}
<div class="tab-nav mt-4" data-profile-tabs>
    <a href="{{ route('profile.show', $ident) }}" class="tab-item {{ request()->routeIs('profile.show') ? 'active' : '' }}">{{ __('Publications') }}</a>
    <a href="{{ route('profile.videos', $ident) }}" class="tab-item {{ request()->routeIs('profile.videos') ? 'active' : '' }}" data-tab-videos>{{ __('Vidéos') }}</a>
    <a href="{{ route('profile.photos', $ident) }}" class="tab-item {{ request()->routeIs('profile.photos') ? 'active' : '' }}" data-tab-photos>{{ __('Photos') }}</a>
    <a href="{{ route('profile.audios', $ident) }}" class="tab-item {{ request()->routeIs('profile.audios') ? 'active' : '' }}" data-tab-audios>{{ __('Audios') }}</a>
    <a href="{{ route('profile.about', $ident) }}" class="tab-item {{ request()->routeIs('profile.about') ? 'active' : '' }}">{{ __('À propos') }}</a>
    <a href="{{ route('profile.friends', $ident) }}" class="tab-item {{ request()->routeIs('profile.friends') ? 'active' : '' }}">{{ __('Amis') }}</a>
</div>
<script>document.querySelectorAll('[data-profile-tabs] .tab-item.active').forEach(function (a) { a.scrollIntoView({ inline: 'center', block: 'nearest' }); });</script>
