<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="{{ auth()->user()?->theme ?? 'orange' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ __('404 — Page introuvable · Attasa') }}</title>
    @vite(['resources/css/app.css'])
    <style>
        body{min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--color-bg,#F0F2F5)}
        .error-icon{font-size:6rem;animation:float 3s ease-in-out infinite}
        @keyframes float{0%,100%{transform:translateY(0)}50%{transform:translateY(-12px)}}
        .gradient-text{background:linear-gradient(135deg,var(--color-primary,#F97316),var(--color-accent,#1877F2));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
    </style>
</head>
<body>
<div class="text-center px-6 max-w-lg mx-auto">
    <div class="error-icon mb-6"><x-icon name="search" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
    <h1 class="text-8xl font-black gradient-text mb-4">404</h1>
    <h2 class="text-2xl font-bold mb-3" style="color:var(--color-text,#1C1E21)">
        {{ __('errors.404_title') }}
    </h2>
    <p class="mb-8" style="color:var(--color-muted,#65676B)">
        {{ __('errors.404_message') }}
    </p>
    <div class="flex gap-3 justify-center flex-wrap">
        <a href="{{ url('/') }}" class="btn-primary px-6 py-3">
            <x-icon name="home" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('app.back_home') }}
        </a>
        <button onclick="history.back()" class="btn-ghost px-6 py-3">
            ← {{ __('app.back') }}
        </button>
    </div>
    <div class="mt-10 text-sm" style="color:var(--color-muted,#65676B)">
        <a href="/" style="color:var(--color-primary,#F97316);font-weight:600">{{ __('attasa') }}</a>
    </div>
</div>
</body>
</html>
