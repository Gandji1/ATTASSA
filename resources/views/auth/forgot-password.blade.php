{{-- Vue reconstruite (l'original était corrompu) --}}
@extends('layouts.guest')
@section('title', 'Mot de passe oublié')
@section('content')
<div class="card card-body space-y-4">
    <h2 class="text-xl font-bold">{{ __('Retrouvez votre compte') }}</h2>
    <form method="POST" action="{{ route('auth.forgot.send') }}" class="space-y-3">
        @csrf
        <input type="text" name="email" value="{{ old('email') }}" class="input w-full" placeholder="{{ __('Numéro de téléphone ou adresse e-mail') }}" autocomplete="username" required>
        <p class="text-xs text-muted">{{ __('Le lien est envoyé à l\'adresse e-mail enregistrée sur votre compte. Sans adresse e-mail enregistrée, la réinitialisation n\'est pas possible : contactez le support.') }}</p>
        @error('email')<p class="text-sm" style="color:#dc2626">{{ $message }}</p>@enderror
        <button class="btn btn-primary w-full">{{ __('Envoyer le lien') }}</button>
    </form>
    <a href="{{ route('auth.login') }}" class="text-sm text-primary">{{ __('← Retour à la connexion') }}</a>
</div>
@endsection
