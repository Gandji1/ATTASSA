@extends('layouts.app')
@section('title', $page->name)
@section('content')
<div class="max-w-4xl mx-auto">
    <div class="relative">
        <img src="{{ $page->cover_url }}" class="w-full h-52 object-cover rounded-b-xl">
        <div class="absolute -bottom-10 left-6">
            <img src="{{ $page->avatar_url }}" class="w-20 h-20 rounded-xl border-4 border-white shadow-lg object-cover">
        </div>
    </div>
    <div class="card rounded-t-none border-t-0 pt-14 pb-4 px-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold flex items-center gap-2">{{ $page->name }}@if($page->is_verified)<span class="text-accent">✓</span>@endif</h1>
                <p class="text-sm text-muted">{{ $page->category }} · {{ number_format($page->followers_count) }} abonnés</p>
            </div>
            <div class="flex gap-2">
                @if($isFollower)
                <button onclick="fetch('/pages/{{ $page->id }}/unfollow',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="btn-ghost">✓ Abonné</button>
                @else
                <button onclick="fetch('/pages/{{ $page->id }}/follow',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="btn-primary">+ Suivre</button>
                @endif
                @if($page->action_button)<a href="{{ $page->action_button_url }}" target="_blank" class="btn-accent">{{ $page->action_button }}</a>@endif
                @if($userRole)<a href="#" class="btn-ghost">⚙️ Gérer</a>@endif
            </div>
        </div>
        @if($page->description)<p class="text-sm text-muted mt-2">{{ $page->description }}</p>@endif
        <div class="tab-nav mt-4"><span class="tab-item active">Publications</span><a href="#" class="tab-item">À propos</a><a href="#" class="tab-item">Avis</a></div>
    </div>
    <div class="mt-4 max-w-xl mx-auto space-y-4 px-2">
        @forelse($posts as $post)
            @include('components.post-card', ['post' => $post])
        @empty
        <div class="card text-center py-10 text-muted">Aucune publication.</div>
        @endforelse
    </div>
</div>
@endsection
