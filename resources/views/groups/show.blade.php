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
                <p class="text-sm text-muted">{{ $group->privacy === 'public' ? '🌍 Public' : '🔒 Privé' }} · {{ number_format($membersCount) }} membres</p>
            </div>
            <div class="flex gap-2">
                @if($ban)
                    <span class="badge bg-red-100 text-red-800">🚫 Exclu {{ $ban->banned_until ? "jusqu'au ".$ban->banned_until->format('d/m/Y') : 'définitivement' }}</span>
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
        </div>
    </div>

    <div class="mt-4 max-w-xl mx-auto space-y-4 px-2">
        {{-- Annonces épinglées --}}
        @foreach($announcements as $annonce)
        <div class="card border-l-4" style="border-left-color:var(--c-primary)">
            <div class="flex items-center justify-between mb-2">
                <span class="text-xs font-bold text-primary">📢 Annonce</span>
                @if($isStaff)
                <button onclick="fetch('{{ route('groups.unannounce', [$group, $annonce->post_id]) }}',{method:'DELETE',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="text-xs text-muted hover:underline">Désépingler</button>
                @endif
            </div>
            @include('components.post-card', ['post' => $annonce->post])
        </div>
        @endforeach

        {{-- Publier dans le groupe --}}
        @if($isMember && !$ban)
        <form class="card space-y-2" x-data="{busy:false,err:''}" @submit.prevent="busy=true;err='';const fd=new FormData($event.target);fd.set('postable_type','group');fd.set('postable_id','{{ $group->id }}');fd.set('privacy','public');fetch('{{ route('posts.store') }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:fd}).then(async r=>{const d=await r.json();if(r.ok)location.reload();else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}})">
            <textarea name="content" rows="2" class="textarea-field" placeholder="Écrire dans {{ $group->name }}…" required></textarea>
            <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
            <div class="text-right"><button class="btn-primary text-sm px-4" :disabled="busy">Publier</button></div>
        </form>
        @endif

        @forelse($posts as $post)
            <div>
                @include('components.post-card', ['post' => $post])
                @if($isStaff && !$announcements->contains('post_id', $post->id))
                <button onclick="fetch('{{ route('groups.announce', [$group, $post->id]) }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(async r=>{const d=await r.json();r.ok?location.reload():alert(d.message||'Erreur')})" class="text-xs text-primary hover:underline mt-1">📢 Épingler comme annonce</button>
                @endif
            </div>
        @empty
        <div class="card text-center py-10 text-muted">{{ $isMember || $group->privacy === 'public' ? 'Aucune publication dans ce groupe.' : 'Rejoignez le groupe pour voir ses publications.' }}</div>
        @endforelse
    </div>
</div>
@endsection
