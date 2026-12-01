{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title', ($post->content ? \Illuminate\Support\Str::limit($post->content, 50) : 'Vidéo').' – Watch')
@section('content')
@php $m = $post->media->first(); @endphp
<div class="max-w-6xl mx-auto px-4 py-6" x-data="watchShow({{ $post->id }})">
    <a href="{{ route('watch.index') }}" class="text-sm text-primary">← Watch</a>
    <div class="grid lg:grid-cols-3 gap-6 mt-3">
        <div class="lg:col-span-2">
            <div class="video-wrapper bg-black rounded-lg overflow-hidden aspect-16-9">
                @if($m)
                <video src="{{ $m->url }}" poster="{{ $m->thumbnail_url }}" controls autoplay playsinline class="w-full h-full"></video>
                @else
                <div class="w-full h-full flex items-center justify-center text-white">Vidéo indisponible</div>
                @endif
            </div>

            <h1 class="text-xl font-bold mt-4">{{ $post->content ?: 'Vidéo' }}</h1>
            <div class="text-sm text-muted">{{ number_format($post->views_count) }} vues · {{ $post->created_at->diffForHumans() }}</div>

            <div class="flex flex-wrap items-center gap-3 mt-4 pb-4" style="border-bottom:1px solid var(--c-border)">
                <img src="{{ $post->user->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-md">
                <div class="flex-1 min-w-0">
                    <a href="{{ route('profile.show', $post->user->username) }}" class="font-semibold">{{ $post->user->full_name }}</a>
                </div>
                <button class="btn btn-ghost" @click="toggleSave()" x-text="saved ? '★ Enregistrée' : '☆ Enregistrer'"></button>
                <a href="{{ route('posts.show', $post) }}" class="btn btn-ghost">Commentaires</a>
            </div>
        </div>

        <div>
            <h2 class="font-bold mb-3">À suivre</h2>
            <div class="space-y-4">
                @forelse($related as $video)
                    @include('watch._card', ['video'=>$video])
                @empty
                    <p class="text-sm text-muted">Aucune autre vidéo.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@push('scripts')
<script>
function watchShow(id){
    const h={'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'};
    return { saved:false,
        async toggleSave(){ const r=await fetch(`/watch/${id}/save`,{method:this.saved?'DELETE':'POST',headers:h}); if(r.ok) this.saved=!this.saved; } };
}
</script>
@endpush
@endsection
