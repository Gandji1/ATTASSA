@extends('layouts.app')
@section('title', Str::limit($post['content'] ?? 'Publication', 60))
@section('content')
<div class="max-w-xl mx-auto px-4 py-6">
    <a href="javascript:history.back()" class="flex items-center gap-2 text-muted text-sm mb-4 hover:text-primary transition">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        Retour
    </a>
    @include('components.post-card', ['post' => $post])
</div>
@endsection
