{{-- Vue reconstruite (l'original était corrompu) --}}
@extends('layouts.guest')
@section('title', 'Vérifiez votre e-mail')
@section('content')
<div class="card card-body space-y-4 text-center">
    <h2 class="text-xl font-bold">{{ __('Vérifiez votre adresse e-mail') }}</h2>
    <p class="text-sm text-muted">{{ __('Un lien de vérification a été envoyé à') }} <b>{{ auth()->user()->email }}</b>{{ __('. Cliquez dessus pour activer votre compte. Pas reçu ?') }}</p>
    @if(session('status'))<p class="text-sm" style="color:#16a34a">{{ session('status') }}</p>@endif
    <form method="POST" action="{{ route('verification.send') }}">@csrf<button class="btn btn-primary">{{ __('Renvoyer le lien') }}</button></form>
    <form method="POST" action="{{ route('auth.logout') }}">@csrf<button class="text-sm text-muted underline">{{ __('Se déconnecter') }}</button></form>
</div>
@endsection
