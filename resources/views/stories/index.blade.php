@extends('layouts.app')
@section('title','Stories')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6 text-center">
    <h1 class="text-2xl font-bold mb-2">Stories</h1>
    <p class="text-muted text-sm mb-6">Les stories apparaissent directement dans votre fil d'actualité</p>
    <a href="{{ route('feed.index') }}" class="btn-primary">← Retour au fil</a>
</div>
@endsection
