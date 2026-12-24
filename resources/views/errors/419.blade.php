<!DOCTYPE html>
<html lang="fr" data-theme="orange">
<head><meta charset="UTF-8"><title>{{ __('Session expirée · Attasa') }}</title>@vite(['resources/css/app.css'])<style>body{min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--c-bg)}</style></head>
<body>
<div class="text-center px-6 max-w-sm mx-auto">
    <div class="text-7xl mb-4"><x-icon name="clock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
    <h2 class="text-xl font-bold mb-2">{{ __('Session expirée') }}</h2>
    <p class="text-muted mb-6 text-sm">{{ __('Votre session a expiré pour des raisons de sécurité. Veuillez actualiser la page.') }}</p>
    <button onclick="location.reload()" class="btn-primary px-6 py-2">{{ __('↺ Actualiser') }}</button>
</div>
</body>
</html>
