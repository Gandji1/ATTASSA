<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="orange" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">
    <title>@yield('title', config('app.name'))</title>
    <meta name="description" content="@yield('description', __('app.tagline'))">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/icons/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="alternate icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="{{ config('installers.theme_color') }}">
    @include('partials.theme-precoce')
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
    @stack('head')
    {{-- Traduction côté navigateur --}}
    <script>window.trad=function(s){return (window.__LANG&&window.__LANG[s])||s;};</script>
    @if(app()->getLocale() !== 'fr')<script src="{{ route('i18n.js', app()->getLocale()) }}"></script>@endif
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="min-h-full" style="background:var(--c-bg)" data-no-install-banner>
    <header class="max-w-5xl mx-auto px-4 py-4 flex items-center justify-between">
        <a href="/" class="flex items-center gap-2 font-brand text-xl font-extrabold gradient-text-brand"><img src="/icons/icon-192.png" alt="" class="w-8 h-8 rounded-lg">{{ __('attasa') }}</a>
        <nav class="flex items-center gap-3 text-sm">
            @guest<a href="{{ route('auth.login') }}" class="btn-ghost btn-sm">{{ __('Connexion') }}</a>@endguest
            @auth<a href="/" class="btn-ghost btn-sm">{{ __('Retour au site') }}</a>@endauth
        </nav>
    </header>
    <main>@yield('content')</main>
    <footer class="max-w-5xl mx-auto px-4 py-8 text-center text-xs text-muted">
        <a href="{{ route('terms') }}">{{ __('Conditions') }}</a> · <a href="{{ route('privacy') }}">{{ __('Confidentialité') }}</a> · <a href="{{ route('cookies') }}">{{ __('Cookies') }}</a> · © {{ date('Y') }} {{ config('app.name') }}
    </footer>
    @include('partials.cookie-consent')
    @include('partials.pwa')
@include('partials.icon-sprite')
</body>
</html>
