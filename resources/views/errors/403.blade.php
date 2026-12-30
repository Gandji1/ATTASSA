<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="{{ auth()->user()?->theme ?? 'orange' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ __('403 — Accès refusé · Attasa') }}</title>
    @vite(['resources/css/app.css'])
    <style>
        body{min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--color-bg,#F0F2F5)}
        .gradient-text{background:linear-gradient(135deg,#ef4444,var(--c-primary,#f97316));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
    </style>
</head>
<body>
<div class="text-center px-6 max-w-lg mx-auto">
    <div class="text-8xl mb-6"><x-icon name="lock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
    <h1 class="text-8xl font-black gradient-text mb-4">403</h1>
    <h2 class="text-2xl font-bold mb-3" style="color:var(--color-text,#1C1E21)">{{ __('Accès refusé') }}</h2>
    <p class="mb-8" style="color:var(--color-muted,#65676B)">{{ __('Vous n\'avez pas les droits nécessaires pour accéder à cette page.') }}</p>
    <div class="flex gap-3 justify-center">
        <a href="{{ url('/') }}" class="btn-primary px-6 py-3"><x-icon name="home" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Accueil') }}</a>
        <button onclick="history.back()" class="btn-ghost px-6 py-3">{{ __('← Retour') }}</button>
    </div>
</div>
</body>
</html>
