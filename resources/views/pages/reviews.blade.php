@extends('layouts.app')
@section('title', $page->name.' — Avis')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <div class="flex items-center gap-4 mb-6">
        <img src="{{ $page->avatar_url }}" class="avatar avatar-lg rounded-xl">
        <div>
            <h1 class="text-xl font-bold">{{ $page->name }} — Avis</h1>
            <div class="flex items-center gap-2 mt-1">
                <div class="flex text-yellow-400">{{ str_repeat('★', round($avgRating)) }}{{ str_repeat('☆', 5 - round($avgRating)) }}</div>
                <span class="font-semibold">{{ number_format($avgRating,1) }}</span>
                <span class="text-muted text-sm">({{ $reviews->total() }} avis)</span>
            </div>
        </div>
    </div>

    @if(!$userReview)
    <div class="card card-body mb-6" x-data="{rating:0,comment:''}">
        <h3 class="font-bold mb-3">Donnez votre avis</h3>
        <div class="flex gap-2 mb-3">
            @for($i=1;$i<=5;$i++)
            <button @click="rating={{ $i }}" :class="rating>={{ $i }}?'text-yellow-400':'text-gray-300'" class="text-3xl transition">★</button>
            @endfor
        </div>
        <textarea x-model="comment" class="textarea-field mb-3" rows="3" placeholder="Partagez votre expérience…"></textarea>
        <button @click="if(rating===0)return alert('Sélectionnez une note');fetch('{{ route('pages.reviews.store', $page) }}',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({rating,comment})}).then(()=>location.reload())" class="btn-primary">Publier l'avis</button>
    </div>
    @endif

    <div class="space-y-4">
        @forelse($reviews as $review)
        <div class="card card-body">
            <div class="flex items-start gap-3">
                <img src="{{ $review->user->avatar_url }}" class="avatar avatar-sm">
                <div class="flex-1">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="font-semibold text-sm">{{ $review->user->full_name }}</span>
                        <div class="text-yellow-400 text-sm">{{ str_repeat('★',$review->rating) }}{{ str_repeat('☆',5-$review->rating) }}</div>
                        <span class="text-xs text-muted ml-auto">{{ $review->created_at->diffForHumans() }}</span>
                    </div>
                    @if($review->comment)<p class="text-sm">{{ $review->comment }}</p>@endif
                </div>
            </div>
        </div>
        @empty
        <div class="card text-center py-8 text-muted">Aucun avis pour le moment.</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $reviews->links() }}</div>
</div>
@endsection
