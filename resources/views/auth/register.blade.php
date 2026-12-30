{{-- Vue reconstruite (l'original était corrompu) --}}
@extends('layouts.guest')
@section('title', 'Inscription – '.config('app.name'))
@section('content')
<div class="card card-body space-y-4">
    <div><h2 class="text-2xl font-bold">{{ __('Créer un compte') }}</h2><p class="text-muted text-sm">{{ __('C\'est rapide et facile.') }}</p></div>
    @if($errors->any())<div class="alert alert-error"><ul class="text-sm list-disc pl-4">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('auth.register.post') }}" class="space-y-3" x-data="{ ind: '{{ \App\Support\Pays::indicatif(old('country')) }}' }">
        @csrf
        <div class="grid grid-cols-2 gap-2">
            <input name="first_name" value="{{ old('first_name') }}" class="input" placeholder="{{ __('Prénom') }}" required>
            <input name="last_name" value="{{ old('last_name') }}" class="input" placeholder="{{ __('Nom') }}" required>
        </div>
        <select name="country" class="input w-full" aria-label="{{ __('Pays') }}" autocomplete="country" required x-on:change="ind = $event.target.selectedOptions[0].dataset.ind || ''">
            <option value="">{{ __('Choisissez votre pays') }}</option>
            @foreach(\App\Support\Pays::liste() as $iso => $nom)
            <option value="{{ $iso }}" data-ind="{{ \App\Support\Pays::indicatif($iso) }}" @selected(old('country') === $iso)>{{ $nom }}</option>
            @endforeach
        </select>
        <input type="tel" name="phone" value="{{ old('phone') }}" class="input w-full" placeholder="{{ __('Numéro de téléphone') }}" autocomplete="tel" inputmode="tel" required>
        <p class="text-xs text-muted">{{ __('Votre numéro sera votre identifiant de connexion.') }}
            <span x-show="ind" x-cloak>{{ __('L\'indicatif est ajouté tout seul :') }} <b x-text="'+' + ind"></b></span></p>
        <input type="password" name="password" class="input w-full" placeholder="{{ __('Nouveau mot de passe') }}" required>
        <input type="password" name="password_confirmation" class="input w-full" placeholder="{{ __('Confirmer le mot de passe') }}" required>
        <label class="input-label">{{ __('Date de naissance') }}</label>
        <input type="date" name="birth_date" value="{{ old('birth_date') }}" class="input w-full" required>
        <label class="input-label">{{ __('Genre') }}</label>
        <div class="flex gap-4 text-sm">
            @foreach(['female'=>'Femme','male'=>'Homme','other'=>'Autre'] as $v=>$l)
            <label class="flex items-center gap-1"><input type="radio" name="gender" value="{{ $v }}" @checked(old('gender')===$v)> {{ $l }}</label>
            @endforeach
        </div>
        <details class="border rounded-lg p-3" style="border-color:var(--c-border)" @if(old('interests')) open @endif>
            <summary class="text-sm font-semibold" style="cursor:pointer">{{ __('Vos centres d\'intérêt (facultatif)') }}</summary>
            <p class="text-xs text-muted mt-1 mb-2">{{ __('Choisissez jusqu\'à 8 sujets : nous vous montrerons plus de ce qui vous plaît. Vous pourrez les changer dans votre profil.') }}</p>
            @include('partials.interests-picker', ['selected' => (array) old('interests', [])])
        </details>
        <label class="flex items-start gap-2 text-xs text-muted"><input type="checkbox" name="terms" value="1" required> {{ __('J\'accepte les') }} <a href="{{ route('terms') }}" class="text-primary">{{ __('conditions d\'utilisation') }}</a>.</label>
        <button class="btn btn-accent btn-full btn-lg w-full">{{ __('S\'inscrire') }}</button>
    </form>
    <div class="text-center text-sm"><a href="{{ route('auth.login') }}" class="text-primary">{{ __('Vous avez déjà un compte ?') }}</a></div>
</div>
@endsection
