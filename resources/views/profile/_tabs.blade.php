@php $ident = $profile->username ?? $profile->id; @endphp
{{-- Onglets du profil : Publications, Vidéos (vidéos, reels, lives enregistrés), Photos, Audios, À propos, Amis --}}
<div class="tab-nav mt-4" data-profile-tabs>
    <a href="{{ route('profile.show', $ident) }}" class="tab-item {{ request()->routeIs('profile.show') ? 'active' : '' }}">Publications</a>
    <a href="{{ route('profile.videos', $ident) }}" class="tab-item {{ request()->routeIs('profile.videos') ? 'active' : '' }}" data-tab-videos>Vidéos</a>
    <a href="{{ route('profile.photos', $ident) }}" class="tab-item {{ request()->routeIs('profile.photos') ? 'active' : '' }}" data-tab-photos>Photos</a>
    <a href="{{ route('profile.audios', $ident) }}" class="tab-item {{ request()->routeIs('profile.audios') ? 'active' : '' }}" data-tab-audios>Audios</a>
    <a href="{{ route('profile.about', $ident) }}" class="tab-item {{ request()->routeIs('profile.about') ? 'active' : '' }}">À propos</a>
    <a href="{{ route('profile.friends', $ident) }}" class="tab-item {{ request()->routeIs('profile.friends') ? 'active' : '' }}">Amis</a>
</div>
<script>document.querySelectorAll('[data-profile-tabs] .tab-item.active').forEach(function (a) { a.scrollIntoView({ inline: 'center', block: 'nearest' }); });</script>
