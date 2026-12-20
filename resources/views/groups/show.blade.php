@extends('layouts.app')
@section('title', $group->name)
@section('content')
<div class="max-w-4xl mx-auto">
    {{-- Couverture --}}
    <div class="relative">
        <img src="{{ $group->cover_url }}" class="w-full h-52 object-cover rounded-b-xl">
        <div class="absolute -bottom-12 left-6">
            <img src="{{ $group->avatar_url }}" class="w-20 h-20 rounded-xl border-4 border-white shadow-lg">
        </div>
    </div>
    <div class="card rounded-t-none border-t-0 mt-0 pt-16 pb-4 px-6">
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $group->name }}</h1>
                <p class="text-sm text-muted flex items-center gap-1.5 flex-wrap" x-data="groupOnline('{{ route('groups.online', $group) }}', {{ $group->onlineMembersCount() }})" x-init="init()">
                    <span><x-icon :name="$group->privacy === 'public' ? 'globe' : 'lock'" class="inline-block w-4 h-4 align-[-0.2em]" /> {{ $group->privacy === 'public' ? 'Public' : 'Privé' }} · {{ number_format($membersCount) }} membres</span>
                    <span>·</span>
                    <a href="{{ route('groups.members', $group) }}" class="inline-flex items-center gap-1 font-semibold text-green-700 hover:underline" data-group-online title="Membres actifs ces 5 dernières minutes">
                        <span class="inline-block w-2 h-2 rounded-full bg-green-500"></span><span x-text="online">{{ $group->onlineMembersCount() }}</span> en ligne
                    </a>
                    <span class="flex -space-x-2 ml-1" x-show="faces.length" x-cloak>
                        <template x-for="f in faces" :key="f.url"><a :href="f.url" :title="f.name"><img :src="f.avatar" class="w-5 h-5 rounded-full border-2 border-white object-cover" alt=""></a></template>
                    </span>
                </p>
            </div>
            <div class="flex gap-2">
                @if($ban)
                    <span class="badge bg-red-100 text-red-800"><x-icon name="ban" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Exclu {{ $ban->banned_until ? "jusqu'au ".$ban->banned_until->format('d/m/Y') : 'définitivement' }}</span>
                @elseif(!$member)
                    <button onclick="fetch('{{ route('groups.join', $group) }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(async r=>{const d=await r.json();if(r.ok&&d.status==='approved')location.reload();else this.textContent=r.ok?'⏳ En attente':(d.message||'Refusé')})" class="btn-primary">+ Rejoindre</button>
                @elseif(!$isMember)
                    <button class="btn-ghost" disabled>⏳ Demande en attente</button>
                @else
                    <button class="btn-ghost">✓ Membre</button>
                    @if($group->user_id !== auth()->id())
                    <button onclick="if(confirm('Quitter ce groupe ?'))fetch('{{ route('groups.leave', $group) }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location='{{ route('groups.index') }}')" class="btn-ghost text-sm">Quitter</button>
                    @endif
                @endif
            </div>
        </div>
        @if($group->description)<p class="text-sm text-muted mt-2">{{ $group->description }}</p>@endif
        <div class="tab-nav mt-4">
            <span class="tab-item active">Publications</span>
            <a href="{{ route('groups.members', $group) }}" class="tab-item">Membres</a>
            @if($group->userRole(auth()->id()) === 'admin' || $group->user_id === auth()->id())<a href="{{ route('groups.settings', $group) }}" class="tab-item">Paramètres</a>@endif
        </div>
        @if($sections->count() || $isStaff)
        <div class="flex flex-wrap items-center gap-2 mt-3" x-data="{adding:false,name:'',err:''}" id="group-sections">
            <a href="{{ route('groups.show', $group) }}" class="badge {{ $section ? 'bg-surface' : 'bg-primary text-white' }}" data-section-chip="all">Tout</a>
            @foreach($sections as $sec)
            <span class="inline-flex items-center gap-1">
                <a href="{{ route('groups.show', [$group, 'section' => $sec->id]) }}" class="badge {{ $section?->id === $sec->id ? 'bg-primary text-white' : 'bg-surface' }}" data-section-chip="{{ $sec->id }}" title="{{ $sec->description }}">{{ $sec->name }} <span class="opacity-70">{{ $sec->posts_count }}</span></a>
                @if($isStaff)
                <button class="text-xs text-muted hover:text-red-600" title="Supprimer la rubrique" data-section-del="{{ $sec->id }}" onclick="if(confirm('Supprimer la rubrique « {{ e($sec->name) }} » ? Ses publications restent dans le groupe.'))act('{{ route('groups.sections.destroy', [$group, $sec]) }}','DELETE').then(()=>location='{{ route('groups.show', $group) }}')">✕</button>
                @endif
            </span>
            @endforeach
            @if($isStaff)
            <button class="badge bg-surface" x-show="!adding" x-on:click="adding=true" data-section-add>+ Rubrique</button>
            <form x-show="adding" x-cloak class="inline-flex items-center gap-1" x-on:submit.prevent="act('{{ route('groups.sections.store', $group) }}','POST',{name}).then(()=>location.reload()).catch(()=>{})">
                <input x-model="name" maxlength="60" class="input-field py-1 text-sm" placeholder="Nom de la rubrique" required data-section-name>
                <button class="btn-primary text-xs py-1 px-2" data-section-save>Créer</button>
            </form>
            @endif
        </div>
        @endif
    </div>

    <div class="mt-4 max-w-xl mx-auto space-y-4 px-2">
        {{-- Annonces épinglées --}}
        @foreach($announcements as $annonce)
        <div class="card card-body border-l-4" style="border-left-color:var(--c-primary)">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-primary"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Annonce</span>
                @if($isStaff)
                <button onclick="act('{{ route('groups.unannounce', [$group, $annonce->post_id]) }}','DELETE').then(()=>location.reload()).catch(()=>{})" class="text-xs text-muted hover:underline">Désépingler</button>
                @endif
            </div>
            @include('components.post-card', ['post' => $annonce->post])
        </div>
        @endforeach

        {{-- Publier dans le groupe --}}
        @if($isMember && !$ban)
        <form class="card card-body space-y-2" x-data="{busy:false,err:''}" @submit.prevent="busy=true;err='';const fd=new FormData($event.target);fd.set('postable_type','group');fd.set('postable_id','{{ $group->id }}');fd.set('privacy','public');fetch('{{ route('posts.store') }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:fd}).then(async r=>{const d=await r.json();if(r.ok)location.reload();else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}})">
            <textarea name="content" rows="2" class="textarea-field" placeholder="Écrire dans {{ $group->name }}…" required></textarea>
            @if($sections->count())
            <select name="group_section_id" class="input-field text-sm"><option value="">Sans rubrique</option>@foreach($sections as $sec)<option value="{{ $sec->id }}" @selected($section?->id === $sec->id)>{{ $sec->name }}</option>@endforeach</select>
            @endif
            <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
            <div class="text-right"><button class="btn-primary text-sm px-4" :disabled="busy">Publier</button></div>
        </form>
        @endif

<div id="live-posts" class="space-y-4">
        @forelse($posts as $post)
            <div>
                @include('components.post-card', ['post' => $post])
                @if($sections->count() && ($isStaff || $post->user_id === auth()->id()))
                <select class="input-field text-xs py-1 mt-1 w-auto" data-post-section="{{ $post->id }}" onchange="act('{{ route('groups.posts.section', [$group, $post->id]) }}','POST',{section_id:this.value||null}).then(()=>toast('Rubrique mise à jour','success'))">
                    <option value="">Sans rubrique</option>@foreach($sections as $sec)<option value="{{ $sec->id }}" @selected($post->group_section_id === $sec->id)>{{ $sec->name }}</option>@endforeach
                </select>
                @endif
                @if($isStaff && !$announcements->contains('post_id', $post->id))
                <button onclick="fetch('{{ route('groups.announce', [$group, $post->id]) }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(async r=>{const d=await r.json();r.ok?location.reload():alert(d.message||'Erreur')})" class="text-xs text-primary hover:underline mt-1"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Épingler comme annonce</button>
                @endif
            </div>
        @empty
        <div class="card text-center py-10 text-muted">{{ $isMember || $group->privacy === 'public' ? 'Aucune publication dans ce groupe.' : 'Rejoignez le groupe pour voir ses publications.' }}</div>
        @endforelse
</div>
<script>document.addEventListener('DOMContentLoaded', () => window.initLiveFeed && window.initLiveFeed({ kind: 'post', list: '#live-posts', url: '/feed/fresh', scope: 'group:{{ $group->id }}', now: {{ now()->timestamp }}, poll: {{ (int) config('feed.poll_seconds', 45) }} }));</script>

        @if($posts instanceof \Illuminate\Contracts\Pagination\Paginator){{ $posts->links() }}@endif
    </div>
</div>
@endsection
