@extends('layouts.app')
@section('title', $titre.' – '.config('app.name'))
@section('description', \Illuminate\Support\Str::limit(strip_tags((string) $texte) ?: $titre, 160))
@push('head')
    @if(!empty($og))
    <link rel="canonical" href="{{ $og['lien'] }}">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:type" content="{{ $og['type'] }}">
    <meta property="og:title" content="{{ $titre }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags((string) $texte) ?: $titre, 200) }}">
    <meta property="og:url" content="{{ $og['lien'] }}">
    @if(!empty($og['image']))<meta property="og:image" content="{{ $og['image'] }}">@endif
    @endif
@endpush
@section('content')
@php $ask = fn ($action) => '$store.login.ask(\''.addslashes($action).'\')'; @endphp
<div class="max-w-2xl mx-auto px-3 sm:px-4 py-4 space-y-4" data-visiteur-fiche>
    <a href="{{ $retour[1] }}" class="text-sm text-primary">← {{ $retour[0] }}</a>
    <article class="card card-flush overflow-hidden">
        @if($image)<img src="{{ $image }}" alt="{{ $titre }}" class="w-full max-h-[28rem] object-cover bg-gray-100">@endif
        @if(!empty($galerie))
        <div class="flex gap-2 p-2 overflow-x-auto">@foreach($galerie as $g)<img src="{{ $g }}" alt="" loading="lazy" class="h-20 w-20 rounded-lg object-cover flex-shrink-0">@endforeach</div>
        @endif
        <div class="p-4 space-y-3">
            <h1 class="text-xl font-extrabold leading-tight">{{ $titre }}</h1>
            @if(!empty($badges))<div class="flex flex-wrap gap-2">@foreach($badges as $b)<span class="badge badge-muted">{{ $b }}</span>@endforeach</div>@endif
            @foreach($infos as $i)<p class="text-sm text-muted">{{ $i }}</p>@endforeach
            @if($texte)<p class="whitespace-pre-line">{{ $texte }}</p>@endif
            <div class="flex flex-wrap gap-2 pt-2">
                @foreach($actions as $k => $a)
                    <button type="button" class="btn {{ $k === 0 ? 'btn-primary' : 'btn-ghost' }}" @click="{{ $ask($a[1]) }}" data-visiteur-action>{{ $a[0] }}</button>
                @endforeach
            </div>
            <p class="text-xs text-muted">{{ __('Pas besoin de compte pour regarder. Un compte gratuit est demandé seulement pour agir.') }}</p>
        </div>
    </article>
</div>
@endsection
