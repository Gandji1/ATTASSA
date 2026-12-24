<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="{{ auth()->user()?->theme ?? 'orange' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ __('500 — Erreur serveur · Attasa') }}</title>
    @vite(['resources/css/app.css'])
    <style>
        body{min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--color-bg,#F0F2F5)}
        .gradient-text{background:linear-gradient(135deg,#6366f1,#8b5cf6);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
        .spin{animation:spin 8s linear infinite;display:inline-block}
        @keyframes spin{to{transform:rotate(360deg)}}
    </style>
</head>
<body>
<div class="text-center px-6 max-w-lg mx-auto">
    <div class="text-8xl mb-6 spin"><x-icon name="settings" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
    <h1 class="text-8xl font-black gradient-text mb-4">500</h1>
    <h2 class="text-2xl font-bold mb-3" style="color:var(--color-text,#1C1E21)">{{ __('Erreur serveur') }}</h2>
    <p class="mb-4" style="color:var(--color-muted,#65676B)">{{ __('Quelque chose s\'est mal passé de notre côté. Nos équipes sont sur le coup.') }}</p>
    <p class="text-sm mb-8" style="color:var(--color-muted,#65676B)">{{ __('Si le problème persiste, contactez') }} <a href="mailto:support@attasabook.com" style="color:var(--color-primary,#F97316)">support@attasabook.com</a></p>
    <div class="flex gap-3 justify-center">
        <a href="{{ url('/') }}" class="btn-primary px-6 py-3"><x-icon name="home" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Accueil') }}</a>
        <button onclick="location.reload()" class="btn-ghost px-6 py-3">{{ __('↺ Réessayer') }}</button>
    </div>
</div>
</body>
</html>
