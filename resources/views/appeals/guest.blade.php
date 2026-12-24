@extends('layouts.guest')
@section('title', 'Recours – '.config('app.name'))
@section('content')
<div class="card card-body space-y-4">
    <h1 class="text-xl font-bold"><x-icon name="scale" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Contester la suspension de mon compte') }}</h1>
    <p class="text-sm text-muted">{{ __('Confirmez votre identité avec votre e-mail et votre mot de passe, puis expliquez votre situation. La réponse vous sera envoyée par e-mail.') }}</p>
    <form method="POST" action="{{ route('appeals.guest.store') }}" class="space-y-3">
        @csrf
        <input type="email" name="email" value="{{ old('email') }}" class="input w-full" placeholder="{{ __('E-mail du compte') }}" required>
        @error('email')<p class="text-sm" style="color:#dc2626">{{ $message }}</p>@enderror
        <input type="password" name="password" class="input w-full" placeholder="{{ __('Mot de passe') }}" required>
        <textarea name="reason" rows="5" minlength="10" maxlength="2000" class="textarea w-full" placeholder="{{ __('Pourquoi cette décision est-elle injuste ?') }}" required>{{ old('reason') }}</textarea>
        @error('reason')<p class="text-sm" style="color:#dc2626">{{ $message }}</p>@enderror
        <textarea name="evidence" rows="2" maxlength="2000" class="textarea w-full" placeholder="{{ __('Éléments complémentaires (optionnel)') }}">{{ old('evidence') }}</textarea>
        <button class="btn btn-primary btn-full w-full">{{ __('Envoyer mon recours') }}</button>
    </form>
    <div class="text-center"><a href="{{ route('auth.login') }}" class="text-sm text-primary">{{ __('← Retour à la connexion') }}</a></div>
</div>
@endsection
