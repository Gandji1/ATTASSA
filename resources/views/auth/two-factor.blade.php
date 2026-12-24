{{-- Vue reconstruite (l'original était corrompu) --}}
@extends('layouts.guest')
@section('title', 'Vérification en deux étapes')
@section('content')
<div class="card card-body space-y-4">
    <h2 class="text-xl font-bold">{{ __('Vérification en deux étapes') }}</h2>
    <p class="text-sm text-muted">{{ __('Saisissez le code à 6 chiffres de votre application d\'authentification, ou l\'un de vos codes de secours (usage unique).') }}</p>
    <form method="POST" action="{{ route('auth.2fa.verify') }}" class="space-y-3">
        @csrf
        <input name="code" inputmode="text" autocomplete="one-time-code" class="input w-full text-center text-2xl tracking-widest" maxlength="10" required autofocus>
        @error('code')<p class="text-sm" style="color:#dc2626">{{ $message }}</p>@enderror
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="trust_device" value="1"> {{ __('Faire confiance à cet appareil') }}</label>
        <button class="btn btn-primary w-full">{{ __('Vérifier') }}</button>
    </form>
    <a href="{{ route('auth.login') }}" class="text-sm text-primary">{{ __('← Retour à la connexion') }}</a>
</div>
@endsection
