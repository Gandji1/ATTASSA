@extends('layouts.app')
@section('title','Passer en direct')
@section('content')
<div class="lv-root" x-data="liveStudio">
  <div class="lv-stage">
    {{-- Aperçu caméra --}}
    <div x-ref="preview" class="lv-preview" :class="{ mirror: facing==='user' }"></div>
    <div class="lv-poster" x-show="camState!=='ready'" x-cloak>
        <div class="lv-poster-inner">
            <div class="text-5xl">📷</div>
            <p class="text-sm opacity-90" x-show="camState==='loading'">Ouverture de la caméra…</p>
            <p class="text-sm" x-show="camState==='error'" x-text="camError" style="color:#fca5a5"></p>
            <button class="btn btn-primary btn-sm" x-show="camState==='error'" @click="openCamera()">Réessayer</button>
        </div>
    </div>
    <div class="lv-shade-top"></div><div class="lv-shade-bottom"></div>

    <div class="lv-top">
        <a href="{{ route('lives.index') }}" class="lv-icon-btn" aria-label="Fermer">✕</a>
        <div class="lv-top-right">
            <button class="lv-icon-btn" @click="flip()" aria-label="Retourner la caméra">🔄</button>
        </div>
    </div>

    {{-- Filtres --}}
    <div class="lv-studio-filters" data-no-swipe>
        <template x-for="(f,k) in filters" :key="k">
            <button :class="{ on: filterKey===k }" @click="setFilter(k)"><span x-text="f.emoji"></span><small x-text="f.label"></small></button>
        </template>
    </div>
    <p class="lv-studio-note" x-show="!filtersOk" x-cloak>Les filtres ne sont pas pris en charge par ce navigateur (utilisez Chrome, Edge ou Firefox).</p>

    {{-- Formulaire --}}
    <form class="lv-studio-form" @submit.prevent="go()">
        <input x-model="form.title" class="lv-input" maxlength="100" placeholder="Donnez un titre à votre live…">
        <div class="lv-privacy">
            <button type="button" :class="{ on: form.privacy==='public' }" @click="form.privacy='public'">🌍 Tout le monde</button>
            <button type="button" :class="{ on: form.privacy==='friends' }" @click="form.privacy='friends'">👥 Amis</button>
            <button type="button" :class="{ on: form.privacy==='only_me' }" @click="form.privacy='only_me'">🔒 Moi (test)</button>
        </div>
        <button type="button" class="lv-more-toggle" @click="more=!more" x-text="more ? '− Moins d\'options' : '+ Plus d\'options (objectif, mode lent, programmation)'"></button>
        <div x-show="more" x-cloak class="lv-more">
            <textarea x-model="form.description" rows="2" maxlength="500" class="lv-input" style="border-radius:.8rem" placeholder="Description (optionnel)"></textarea>
            <div class="grid grid-cols-2 gap-2">
                <input x-model="form.goal_amount" type="number" min="100" step="100" class="lv-input" placeholder="Objectif cadeaux (XOF)">
                <input x-model="form.goal_label" class="lv-input" maxlength="60" placeholder="Intitulé de l'objectif">
            </div>
            <select x-model="form.slow_mode_seconds" class="lv-input"><option value="0">Mode lent : désactivé</option>@foreach(config('live.slow_mode_options') as $s)@if($s>0)<option value="{{ $s }}">Mode lent : {{ $s }} s</option>@endif @endforeach</select>
            <label class="lv-switch"><input type="checkbox" x-model="form.allow_comments"> Commentaires</label>
            <label class="lv-switch"><input type="checkbox" x-model="form.allow_reactions"> Cœurs</label>
            <label class="block text-xs opacity-80">Programmer pour plus tard (optionnel)<input x-model="form.scheduled_at" type="datetime-local" class="lv-input"></label>
        </div>
        <p x-show="err" x-text="err" class="text-sm" style="color:#fca5a5"></p>
        <button class="lv-go" :disabled="starting" x-text="form.scheduled_at ? '📅 Programmer' : '🔴 GO LIVE'"></button>
    </form>

    <div class="lv-countdown" x-show="countdown>0" x-cloak><span :key="countdown" x-text="countdown"></span></div>
  </div>
</div>
@endsection
