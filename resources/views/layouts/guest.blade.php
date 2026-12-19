<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="orange" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name'))</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/icons/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="alternate icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/images/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="{{ config('installers.theme_color') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="min-h-full flex items-center justify-center p-4" style="background:var(--c-bg)">
    <div class="w-full max-w-5xl grid md:grid-cols-2 gap-10 items-center">
        <div class="hidden md:block">
            <h1 class="font-brand text-5xl font-extrabold gradient-text-brand mb-4">attasabook</h1>
            <p class="text-xl text-muted leading-relaxed">Restez connecté avec vos proches, partagez vos moments et découvrez votre communauté.</p>
        </div>
        <div>
            @if(session('error'))<div class="alert alert-error mb-4">{{ session('error') }}</div>@endif
            @if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
            @yield('content')
            <p class="text-center text-xs text-muted mt-6">
                <a href="{{ route('terms') }}">Conditions</a> · <a href="{{ route('privacy') }}">Confidentialité</a> · <a href="{{ route('cookies') }}">Cookies</a> · <a href="{{ route('installer') }}">Installer l'application</a> · <a href="#" onclick="event.preventDefault();window.dispatchEvent(new Event('cookie-settings'))">Mes choix</a> · © {{ date('Y') }} Attasa Book
            </p>
        </div>
    </div>
    @include('partials.cookie-consent')
    @include('partials.pwa')
</body>
</html>
