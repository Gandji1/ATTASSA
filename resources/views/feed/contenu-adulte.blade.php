@extends('layouts.app')
@section('title', 'Contenu réservé aux adultes')
@push('meta')<meta name="robots" content="noindex, nofollow">@endpush
@section('content')
{{-- Lien direct vers un contenu réservé aux adultes : rien n'est montré tant que la personne n'a pas confirmé. --}}
<div class="max-w-md mx-auto px-4 py-10">
    <div class="card card-body text-center space-y-4">
        <div class="mx-auto w-14 h-14 rounded-full flex items-center justify-center" style="background:var(--c-hover)">
            <x-icon name="eye-off" class="w-7 h-7 text-muted" />
        </div>

        <h1 class="text-lg font-bold">{{ __('Contenu réservé aux adultes') }}</h1>
        <p class="text-sm text-muted">
            {{ __('Cette publication a été signalée comme réservée aux adultes. Elle n\'apparaît nulle part publiquement
            sur Attasa : ni dans le fil, ni dans la recherche, ni dans les hashtags.') }}
        </p>
        <p class="text-sm text-muted">
            {{ __('Vous ne la voyez que parce que quelqu\'un vous a envoyé son lien. Pour l\'ouvrir, confirmez que vous
            avez 18 ans ou plus. Ce choix activera ce type de contenu dans vos centres d\'intérêt ; vous pourrez
            le désactiver à tout moment dans vos paramètres.') }}
        </p>

        <form method="POST" action="{{ route('contenu-adulte.activer') }}" class="space-y-2">
            @csrf
            <input type="hidden" name="retour" value="{{ route('posts.show', $post->id) }}">
            <button type="submit" class="btn btn-primary w-full">{{ __('J\'ai 18 ans ou plus, afficher ce contenu') }}</button>
        </form>
        <a href="{{ route('feed.index') }}" class="btn btn-ghost w-full">{{ __('Non merci, retourner au fil') }}</a>

        <p class="text-[11px] text-muted pt-2 border-t" style="border-color:var(--c-border)">
            {{ __('Un contenu qui met en scène une personne mineure ou qui n\'a pas consenti est interdit et puni par la loi.') }}
            <a href="{{ route('posts.show', $post->id) }}#signaler" class="text-primary">{{ __('Signalez-le') }}</a> {{ __(': il sera retiré.') }}
        </p>
    </div>
</div>
@endsection
