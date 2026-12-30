@extends('layouts.app')
@section('title','Modifier le profil')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6" x-data="{tab:'basic'}">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="pencil" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Modifier le profil') }}</h1>

    {{-- Onglets --}}
    <div class="tabs mb-6">
        <button @click="tab='basic'"  :class="tab==='basic' ?'tab active':'tab'">{{ __('Infos de base') }}</button>
        <button @click="tab='about'"  :class="tab==='about' ?'tab active':'tab'">{{ __('À propos') }}</button>
        <button @click="tab='privacy'":class="tab==='privacy'?'tab active':'tab'">{{ __('Confidentialité') }}</button>
        <button @click="tab='account'":class="tab==='account'?'tab active':'tab'">{{ __('Compte') }}</button>
    </div>

    {{-- Infos de base --}}
    <div x-show="tab==='basic'" class="card card-body space-y-4">
        <form class="space-y-4" onsubmit="event.preventDefault();const fd=new FormData(this);fetch('/profile',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','X-HTTP-Method-Override':'PUT'},body:fd}).then(r=>r.json()).then(d=>d.success?window.toast('Profil mis à jour !','success'):window.toast('Erreur','error'))">
            @csrf @method('PUT')
            <div class="flex items-center gap-4 mb-4">
                <div class="relative">
                    <img src="{{ auth()->user()->avatar_url }}" id="avatar-preview" class="avatar avatar-2xl">
                    <label class="absolute bottom-0 right-0 w-8 h-8 bg-primary rounded-full flex items-center justify-center cursor-pointer text-white text-sm">
                        <input type="file" name="avatar_file" accept="image/*" class="hidden"
                               onchange="const r=new FileReader();r.onload=e=>document.getElementById('avatar-preview').src=e.target.result;r.readAsDataURL(this.files[0])">
                        <x-icon name="camera" class="w-4 h-4" />
                    </label>
                </div>
                <div class="text-sm text-muted">{{ __('JPG, PNG, GIF · max 5 Mo') }}</div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div><label class="input-label">{{ __('Prénom *') }}</label><input type="text" name="first_name" value="{{ auth()->user()->first_name }}" class="input" required></div>
                <div><label class="input-label">{{ __('Nom *') }}</label><input type="text" name="last_name" value="{{ auth()->user()->last_name }}" class="input" required></div>
            </div>
            <div><label class="input-label">{{ __('Nom d\'utilisateur') }}</label><input type="text" name="username" value="{{ auth()->user()->username }}" class="input" placeholder="@username"></div>
            <div><label class="input-label">{{ __('Bio') }} <span class="text-muted font-normal">{{ __('(max 101 caractères)') }}</span></label><textarea name="bio" class="textarea" rows="3" maxlength="101">{{ auth()->user()->bio }}</textarea></div>
            <div><label class="input-label">{{ __('Site web') }}</label><input type="url" name="website" value="{{ auth()->user()->website }}" class="input" placeholder="{{ __('https://') }}"></div>
            <button type="submit" class="btn btn-primary">{{ __('Sauvegarder') }}</button>
        </form>
    </div>

    {{-- À propos --}}
    <div x-show="tab==='about'" x-cloak class="card card-body space-y-4">
        <form class="space-y-4" onsubmit="event.preventDefault();const fd=new FormData(this);fetch('/profile',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','X-HTTP-Method-Override':'PUT'},body:fd}).then(r=>r.json()).then(d=>window.toast(d.success?'Sauvegardé !':'Erreur',d.success?'success':'error'))">
            @csrf @method('PUT')
            <div><label class="input-label">{{ __('Pays') }}</label>
                <select name="country" class="select">
                    <option value="">{{ __('Non précisé') }}</option>
                    @foreach(\App\Support\Pays::liste() as $iso => $nom)<option value="{{ $iso }}" @selected(auth()->user()->country === $iso)>{{ $nom }}</option>@endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div><label class="input-label">{{ __('Ville actuelle') }}</label><input type="text" name="current_city" value="{{ auth()->user()->current_city }}" class="input" placeholder="{{ __('Abidjan, Paris…') }}"></div>
                <div><label class="input-label">{{ __('Ville natale') }}</label><input type="text" name="hometown" value="{{ auth()->user()->hometown }}" class="input"></div>
            </div>
            <div><label class="input-label">{{ __('Date de naissance') }}</label><input type="date" name="birth_date" value="{{ auth()->user()->birth_date?->format('Y-m-d') }}" class="input"></div>
            <div><label class="input-label">{{ __('Genre') }}</label>
                <select name="gender" class="select">
                    <option value="">{{ __('Non précisé') }}</option>
                    <option value="male"   {{ auth()->user()->gender==='male'?'selected':'' }}>{{ __('Homme') }}</option>
                    <option value="female" {{ auth()->user()->gender==='female'?'selected':'' }}>{{ __('Femme') }}</option>
                    <option value="other"  {{ auth()->user()->gender==='other'?'selected':'' }}>{{ __('Autre') }}</option>
                </select>
            </div>
            <div><label class="input-label">{{ __('Situation amoureuse') }}</label>
                <select name="relationship_status" class="select">
                    <option value="">{{ __('Non précisé') }}</option>
                    @foreach(['Célibataire','En couple','Marié(e)','Fiancé(e)','C\'est compliqué','Divorcé(e)','Veuf/Veuve'] as $s)
                    <option value="{{ $s }}" {{ auth()->user()->relationship_status===$s?'selected':'' }}>{{ $s }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-primary">{{ __('Sauvegarder') }}</button>
        </form>
    </div>

    {{-- Centres d'intérêt --}}
    <div x-show="tab==='about'" x-cloak class="card card-body mt-4">
        <h3 class="font-bold mb-1">{{ __('Centres d\'intérêt') }}</h3>
        <p class="text-xs text-muted mb-3">{{ __('Au plus 8. Ils servent à vous montrer plus de ce qui vous plaît ; si vous acceptez la publicité personnalisée, ils aident aussi les annonceurs à vous proposer des boosts utiles.') }}</p>
        <form onsubmit="event.preventDefault();var v=[].map.call(this.querySelectorAll('input:checked'),function(i){return i.value});act('/profile/interests','PUT',{interests:v}).then(function(){toast('Centres d\'intérêt enregistrés.','success')}).catch(function(){})">
            @include('partials.interests-picker', ['selected' => auth()->user()->interests ?? []])
            <button type="submit" class="btn btn-primary mt-3">{{ __('Enregistrer') }}</button>
        </form>
    </div>

    {{-- Confidentialité --}}
    <div x-show="tab==='privacy'" x-cloak class="card card-body space-y-4">
        <a href="{{ route('settings.index') }}" class="btn btn-ghost">
            <x-icon name="settings" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Gérer les paramètres de confidentialité') }}
        </a>
    </div>

    {{-- Compte --}}
    <div x-show="tab==='account'" x-cloak class="card card-body space-y-4">
        <div>
            <label class="input-label">{{ __('Adresse email') }}</label>
            <input type="email" value="{{ auth()->user()->email }}" class="input" disabled>
            <p class="text-xs text-muted mt-1">{{ __('L\'email ne peut être modifié que via les paramètres de sécurité.') }}</p>
        </div>
        <div>
            <label class="input-label">{{ __('Téléphone') }}</label>
            <input type="tel" value="{{ auth()->user()->phone }}" class="input" disabled>
        </div>
        <a href="{{ route('settings.index') }}" class="btn btn-ghost"><x-icon name="settings" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Modifier via Paramètres') }}</a>
    </div>
</div>
@endsection
