@extends('layouts.app')
@section('title', $profile->full_name)
@section('content')
<div class="max-w-4xl mx-auto">
    {{-- Couverture & Avatar --}}
    <div class="relative">
        <img src="{{ $profile->cover_url }}" alt="Photo de couverture" data-profile-cover class="w-full h-40 sm:h-64 object-cover sm:rounded-t-2xl">
        @if($is_owner)
        <label class="absolute bottom-3 right-3 btn-ghost text-sm cursor-pointer">
            <input type="file" class="hidden" accept="image/*" onchange="uploadProfileImage(this, 'cover')">
            <x-icon name="camera" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Modifier
        </label>
        @endif
        <div class="absolute -bottom-16 left-6">
            <div class="relative">
                <img src="{{ $profile->avatar_url }}" class="avatar avatar-2xl border-4 shadow-lg" style="border-color:var(--c-card)" @if($is_owner) data-profile-avatar @endif>
                @if($is_owner)
                <label class="absolute bottom-1 right-1 w-8 h-8 bg-surface rounded-full flex items-center justify-center cursor-pointer border border-border shadow text-sm">
                    <input type="file" class="hidden" accept="image/*" onchange="uploadProfileImage(this, 'avatar')">
                    <x-icon name="camera" class="w-4 h-4" />
                </label>
                @endif
            </div>
        </div>
    </div>

    {{-- Infos & Actions --}}
    <div class="pt-[4.75rem] px-4 sm:px-6 pb-4 card rounded-t-none border-t-0">
        <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold flex items-center gap-2">
                    {{ $profile->full_name }}
                    @if($profile->is_verified)<span class="text-accent text-xl">✓</span>@endif
                </h1>
                @if($profile->bio)<p class="text-muted text-sm mt-1">{{ $profile->bio }}</p>@endif
                <p class="text-sm text-muted mt-1">
                    {{ $friends_count ?? 0 }} ami{{ ($friends_count??0)>1?'s':'' }}
                    @if($mutual_friends->count()) · {{ $mutual_friends->count() }} ami{{ $mutual_friends->count()>1?'s':'' }} en commun @endif
                </p>
                {{-- Avatars amis communs --}}
                @if(isset($mutual_friends) && $mutual_friends->count())
                <div class="flex -space-x-2 mt-2">
                    @foreach($mutual_friends->take(5) as $mf)
                    <img src="{{ $mf->avatar_url }}" title="{{ $mf->full_name }}" class="avatar w-7 h-7 border-2 border-white">
                    @endforeach
                </div>
                @endif
            </div>
            {{-- Boutons d'action --}}
            <div class="flex items-center gap-2 flex-wrap" x-data="{menu:false}">
                @if($is_owner)
                    <a href="{{ route('profile.edit') }}" class="btn-ghost"><x-icon name="pencil" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Modifier le profil</a>
                @else
                    @if($friendship_status === 'friends')
                        <button class="btn-ghost" onclick="if(confirm('Retirer {{ e($profile->first_name) }} de vos amis ?')) act('/friends/{{ $profile->id }}','DELETE').then(()=>location.reload())"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Amis</button>
                    @elseif($friendship_status === 'sent')
                        <button class="btn-ghost" onclick="act('/friendships/{{ $friendship_id }}','DELETE').then(()=>location.reload())"><x-icon name="mail" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Demande envoyée · Annuler</button>
                    @elseif($friendship_status === 'received')
                        <button class="btn-primary" onclick="act('/friendships/{{ $friendship_id }}/accept').then(()=>location.reload())">✓ Accepter</button>
                        <button class="btn-ghost" onclick="act('/friendships/{{ $friendship_id }}/decline').then(()=>location.reload())">Refuser</button>
                    @elseif(! $is_blocked_by_me)
                        <button class="btn-primary" onclick="act('/friends/{{ $profile->id }}/send').then(()=>location.reload())">+ Ajouter</button>
                    @endif
                    @unless($is_blocked_by_me)
                    <button class="btn-ghost" onclick="act('/conversations/private','POST',{user_id:{{ $profile->id }}}).then(d=>window.location='/messages/'+d.conversation_id)"><x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Message</button>
                    @if($is_following)
                        <button class="btn-ghost" onclick="act('/users/{{ $profile->id }}/unfollow').then(()=>location.reload())">✓ Suivi</button>
                    @else
                        <button class="btn-accent" onclick="act('/users/{{ $profile->id }}/follow').then(()=>location.reload())">+ Suivre</button>
                    @endif
                    @endunless
                    <div class="relative">
                        <button class="btn-ghost" @click="menu=!menu" @click.outside="menu=false" aria-label="Plus d'options">⋯</button>
                        <div x-show="menu" x-cloak class="absolute right-0 mt-1 w-56 bg-white rounded-lg shadow-lg border z-30 py-1 text-sm">
                            @if($is_blocked_by_me)
                                <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="act('/users/{{ $profile->id }}/unblock').then(()=>location.reload())"><x-icon name="lock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Débloquer</button>
                            @else
                                @if($is_muted)
                                    <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="act('/users/{{ $profile->id }}/unmute').then(()=>location.reload())"><x-icon name="bell" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Réafficher dans mon fil</button>
                                @else
                                    <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="act('/users/{{ $profile->id }}/mute').then(()=>{toast('Publications masquées de votre fil','success');location.reload()})"><x-icon name="bell-off" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Masquer de mon fil</button>
                                @endif
                                <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="act('/users/{{ $profile->id }}/{{ $is_restricted ? 'unrestrict' : 'restrict' }}').then(()=>location.reload())">{{ $is_restricted ? 'Lever la restriction' : 'Restreindre' }}</button>
                                @if($friendship_status === 'friends')
                                    <a href="{{ route('friends.lists') }}" class="block px-3 py-2 hover:bg-gray-50"><x-icon name="list" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Gérer mes listes d'amis</a>
                                @endif
                                <button class="w-full text-left px-3 py-2 hover:bg-gray-50 text-red-600" onclick="if(confirm('Bloquer {{ e($profile->first_name) }} ? Vous ne serez plus amis ni abonnés.')) act('/users/{{ $profile->id }}/block').then(()=>window.location='/friends')"><x-icon name="ban" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Bloquer</button>
                            @endif
                            <button class="w-full text-left px-3 py-2 hover:bg-gray-50" onclick="reportContent('App\\Models\\User',{{ $profile->id }})"><x-icon name="flag" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Signaler</button>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Onglets profil --}}
        <div class="tab-nav mt-4">
            <a href="{{ route('profile.show', $profile->username ?? $profile->id) }}" class="tab-item {{ request()->routeIs('profile.show') && !request()->segment(3) ? 'active' : '' }}">Publications</a>
            <a href="{{ route('profile.about',  $profile->username ?? $profile->id) }}" class="tab-item {{ request()->routeIs('profile.about')   ? 'active' : '' }}">À propos</a>
            <a href="{{ route('profile.friends',$profile->username ?? $profile->id) }}" class="tab-item {{ request()->routeIs('profile.friends') ? 'active' : '' }}">Amis</a>
            <a href="{{ route('profile.photos', $profile->username ?? $profile->id) }}" class="tab-item {{ request()->routeIs('profile.photos')  ? 'active' : '' }}">Photos</a>
        </div>
    </div>

    {{-- Contenu --}}
    @if(!$can_view)
    <div class="card mt-4 text-center py-10">
        <svg class="w-16 h-16 mx-auto mb-4 text-muted opacity-40" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
        <h3 class="text-lg font-bold mb-1">Profil privé</h3>
        <p class="text-muted text-sm">Devenez ami(e) avec {{ $profile->first_name }} pour voir son profil.</p>
    </div>
    @else
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mt-4 px-0">
        {{-- Colonne gauche --}}
        <div class="lg:col-span-1 space-y-4">
            {{-- À propos résumé --}}
            <div class="card card-body">
                <h3 class="section-title">À propos</h3>
                @if($profile->current_city)<p class="text-sm flex items-center gap-2 mb-2"><x-icon name="building" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Vit à <strong>{{ $profile->current_city }}</strong></p>@endif
                @if($profile->hometown)<p class="text-sm flex items-center gap-2 mb-2"><x-icon name="home" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Originaire de <strong>{{ $profile->hometown }}</strong></p>@endif
                @if($work_education->count())
                    @foreach($work_education->take(2) as $we)
                    <p class="text-sm flex items-center gap-2 mb-2">
                        <x-icon :name="$we->type === 'work' ? 'briefcase' : 'graduation'" class="w-4 h-4" />
                        {{ $we->position_or_degree }} à <strong>{{ $we->organization }}</strong>
                    </p>
                    @endforeach
                @endif
                @if($is_owner)<a href="{{ route('profile.edit') }}" class="text-accent text-sm hover:underline">+ Modifier les infos</a>@endif
            </div>
            {{-- Highlights stories --}}
            @if(isset($story_highlights) && $story_highlights->count())
            <div class="card card-body">
                <h3 class="section-title">Points forts</h3>
                <div class="flex gap-3 overflow-x-auto no-scrollbar">
                    @foreach($story_highlights as $hl)
                    <div class="flex-shrink-0 text-center cursor-pointer" @click="$dispatch('open-highlight',{id:{{ $hl->id }}})">
                        <div class="w-14 h-14 rounded-full story-ring mx-auto mb-1 overflow-hidden">
                            <img src="{{ $hl->cover_url ?? $hl->stories->first()?->media_url ?? asset('images/default-avatar.svg') }}" class="w-full h-full object-cover">
                        </div>
                        <p class="text-xs truncate w-14">{{ $hl->title }}</p>
                    </div>
                    @endforeach
                </div>
            </div>
            <x-stories-viewer :stories="[]"/>
            @endif
        </div>

        {{-- Publications --}}
        <div class="lg:col-span-2 space-y-4">
            @if($is_owner)
            <div class="card card-body">
                <div class="flex items-center gap-3">
                    <img src="{{ auth()->user()->avatar_url }}" class="avatar avatar-md">
                    <button @click="$dispatch('open-create-post')" class="flex-1 text-left px-4 py-2 rounded-full text-muted bg-surface hover:bg-hover text-sm transition">
                        Quoi de neuf, {{ auth()->user()->first_name }} ?
                    </button>
                </div>
            </div>
            @endif
<div id="live-posts" class="space-y-4">
            @forelse($posts ?? [] as $post)
                @include('components.post-card', ['post' => $post])
            @empty
            <div class="card text-center py-10 text-muted">
                <p>Aucune publication pour l'instant.</p>
            </div>
            @endforelse
</div>
<script>document.addEventListener('DOMContentLoaded', () => window.initLiveFeed && window.initLiveFeed({ kind: 'post', list: '#live-posts', url: '/feed/fresh', scope: 'user:{{ $profile->id }}', now: {{ now()->timestamp }}, poll: {{ (int) config('feed.poll_seconds', 45) }} }));</script>

            @if(isset($posts) && method_exists($posts, 'links'))
            <div>{{ $posts->links() }}</div>
            @endif
        </div>
    </div>
    @endif
</div>
@endsection
