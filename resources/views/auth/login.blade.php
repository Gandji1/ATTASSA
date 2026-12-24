{{-- Vue reconstruite (l'original était corrompu) --}}
@extends('layouts.guest')
@section('title', 'Connexion – '.config('app.name'))
@section('content')
<div class="card card-body space-y-4">
    <h2 class="text-2xl font-bold text-center md:hidden font-brand gradient-text-brand">{{ __('attasa') }}</h2>
    <form method="POST" action="{{ route('auth.login.post') }}" class="space-y-3">
        @csrf
        <input type="text" name="login" value="{{ old('login') }}" class="input w-full" placeholder="{{ __('Numéro de téléphone') }}" autocomplete="username" inputmode="tel" required autofocus>
        <input type="password" name="password" class="input w-full" placeholder="{{ __('Mot de passe') }}" autocomplete="current-password" required>
        @error('login')<p class="text-sm" style="color:#dc2626">{{ $message }}</p>@enderror
        @if(session('banned_appeal') || $errors->has('banned'))<p class="text-sm"><a href="{{ route('appeals.guest') }}" class="text-primary">{{ __('Contester cette décision (recours)') }}</a></p>@endif
        @if(session('status'))<p class="text-sm" style="color:#16a34a">{{ session('status') }}</p>@endif
        @error('password')<p class="text-sm" style="color:#dc2626">{{ $message }}</p>@enderror
        <p class="text-xs text-muted">{{ __('Vous restez connecté sur cet appareil jusqu\'à ce que vous vous déconnectiez.') }}</p>
        <button class="btn btn-primary btn-full btn-lg w-full">{{ __('Se connecter') }}</button>
    </form>
    <div class="text-center"><a href="{{ route('auth.forgot') }}" class="text-sm text-primary">{{ __('Mot de passe oublié ?') }}</a></div>
    <div class="divider"></div>
    <div class="text-center">
        <a href="{{ route('auth.register') }}" class="btn btn-accent">{{ __('Créer un nouveau compte') }}</a>
    </div>
    @php $socials = \App\Support\SocialAuth::available(); @endphp
    @if(count($socials))
    <div class="grid gap-2" style="grid-template-columns:repeat({{ count($socials) }},minmax(0,1fr))">
        @foreach($socials as $prov)
        <a href="{{ route('auth.social', $prov) }}" class="btn btn-ghost">{{ \App\Support\SocialAuth::label($prov) }}</a>
        @endforeach
    </div>
    @endif
</div>
@endsection
