{{-- Vue reconstruite (l'original était corrompu) --}}
@extends('layouts.guest')
@section('title', 'Nouveau mot de passe')
@section('content')
<div class="card card-body space-y-4">
    <h2 class="text-xl font-bold">{{ __('Choisissez un nouveau mot de passe') }}</h2>
    <form method="POST" action="{{ route('auth.reset.update') }}" class="space-y-3">
        @csrf
        <input type="hidden" name="token" value="{{ $token ?? request('token') }}">
        <input type="email" name="email" value="{{ request('email') }}" class="input w-full" placeholder="{{ __('Adresse e-mail') }}" required>
        <input type="password" name="password" class="input w-full" placeholder="{{ __('Nouveau mot de passe') }}" required>
        <input type="password" name="password_confirmation" class="input w-full" placeholder="{{ __('Confirmer') }}" required>
        @if($errors->any())<p class="text-sm" style="color:#dc2626">{{ $errors->first() }}</p>@endif
        <button class="btn btn-primary w-full">{{ __('Réinitialiser') }}</button>
    </form>
</div>
@endsection
