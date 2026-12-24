<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="{{ auth()->user()?->theme ?? 'orange' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $title }} {{ __('· Attasa') }}</title>
    @vite(['resources/css/app.css'])
    <style>
        body{min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--color-bg,#F0F2F5)}
    </style>
</head>
<body>
<div class="text-center px-6 max-w-lg mx-auto">
    <div class="text-8xl mb-6"><x-icon name="wrench" class="w-20 h-20 mx-auto text-primary" :stroke="1.4" /></div>
    <h1 class="text-3xl font-black mb-3" style="color:var(--color-text,#1C1E21)">{{ $title }}</h1>
    <p class="mb-8" style="color:var(--color-muted,#65676B)">{{ $message }}</p>
    <div class="flex gap-3 justify-center">
        @auth
            <a href="{{ route('feed.index') }}" class="btn-primary px-6 py-3"><x-icon name="home" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Accueil') }}</a>
        @else
            <a href="{{ route('auth.login') }}" class="btn-primary px-6 py-3">{{ __('Se connecter') }}</a>
        @endauth
    </div>
</div>
</body>
</html>
