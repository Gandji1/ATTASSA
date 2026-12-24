@extends('layouts.app')
@section('title', 'Vidéos – '.config('app.name'))
@section('description', 'Regardez les vidéos de la communauté, sans compte.')
@section('content')
<div class="max-w-2xl mx-auto px-3 sm:px-4 py-4 space-y-4">
    <h1 class="text-xl font-extrabold"><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Vidéos') }}</h1>
    @if($posts->isEmpty())
        <x-empty icon="🎬" :title="__('Aucune vidéo pour l\'instant')" :text="__('Les vidéos publiques apparaîtront ici.')" href="{{ route('auth.register') }}" action="Créer un compte" />
    @else
        <div id="feed-list" class="space-y-4">
            @foreach($posts as $post) @include('components.post-card', ['post' => $post]) @endforeach
        </div>
        @include('visiteur._defilement', ['posts' => $posts, 'extra' => '&videos=1'])
    @endif
</div>
@endsection
