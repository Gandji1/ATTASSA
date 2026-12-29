@extends('layouts.app')
@section('no_back', true)
@section('title','Passer en direct')
@section('no_bottom_nav', '1')
@section('content')
@include('partials.live-icons')
<div class="lv-root" x-data="liveStudio">
  <div class="lv-stage lv-is-host" @touchstart.passive="pinchStart($event)" @touchmove.passive="pinchMove($event)" @touchend.passive="pinchEnd()">
    {{-- Aperçu caméra --}}
    <div x-ref="preview" class="lv-preview"></div>
    <div class="lv-poster" x-show="camState!=='ready'" x-cloak>
        <div class="lv-poster-inner">
            <svg class="lv-i lv-i-xl"><use href="#i-camera"/></svg>
            <p class="text-sm opacity-90" x-show="camState==='loading'">{{ __('Ouverture de la caméra…') }}</p>
            <p class="text-sm" x-show="camState==='error'" x-text="camError" style="color:#fca5a5"></p>
            <button class="btn btn-primary btn-sm" x-show="camState==='error'" @click="openCamera()">{{ __('Réessayer') }}</button>
        </div>
    </div>
    <div class="lv-shade-top"></div><div class="lv-shade-bottom"></div>

    <div class="lv-top">
        <a href="{{ route('lives.index') }}" class="lv-icon-btn" aria-label="{{ __('Fermer') }}"><svg class="lv-i"><use href="#i-x"/></svg></a>
    </div>

    {{-- Outils caméra --}}
    <div class="lv-rail lv-rail-studio" data-no-swipe>
        <button type="button" class="lv-rb" @click="flip()" aria-label="{{ __('Retourner la caméra') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-flip-cam"/></svg></span><em>{{ __('Retourner') }}</em></button>
        <button type="button" class="lv-rb" :class="{ on: dual }" x-show="canDual" @click="toggleDual()" aria-label="{{ __('Utiliser les deux caméras') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-dual-cam"/></svg></span><em x-text="dual ? 'Solo' : '2 caméras'"></em></button>
        <button type="button" class="lv-rb" x-show="dual" x-cloak @click="swapCams()" aria-label="{{ __('Échanger les deux caméras') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-flip-cam"/></svg></span><em>{{ __('Échanger') }}</em></button>
        <button type="button" class="lv-rb" :class="{ on: mirror }" @click="toggleMirror()" aria-label="{{ __('Miroir') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-mirror"/></svg></span><em>{{ __('Miroir') }}</em></button>
        <button type="button" class="lv-rb" :class="{ on: zoomOpen || zoom>1.01 }" @click="zoomOpen=!zoomOpen" aria-label="{{ __('Zoom') }}"><span class="lv-rb-ic"><svg class="lv-i"><use href="#i-zoom"/></svg></span><em x-text="zoom>1.01 ? zoom.toFixed(1)+'×' : trad('Zoom')"></em></button>
    </div>
    <div class="lv-zoombar lv-zoombar-studio" data-no-swipe x-show="zoomOpen" x-cloak>
        <template x-for="z in [1,2,3,5]" :key="z"><button type="button" :class="{ on: Math.abs(zoom - z) < 0.15 }" @click="setZoom(z)" x-text="z+'×'"></button></template>
        <input type="range" min="1" max="5" step="0.05" :value="zoom" @input="setZoom($event.target.value)" aria-label="{{ __('Niveau de zoom') }}">
    </div>
    <div class="lv-zoom-ind" x-show="zoomFlash" x-transition.opacity x-cloak x-text="zoom.toFixed(1)+'×'"></div>

    {{-- Filtres --}}
    <div class="lv-studio-filters" data-no-swipe>
        <template x-for="(f,k) in filters" :key="k">
            <button type="button" :class="{ on: filterKey===k }" @click="setFilter(k)"><i class="lv-fswatch" :style="'filter:'+(f.css||'none')"></i><small x-text="f.label"></small></button>
        </template>
    </div>
    <p class="lv-studio-note" x-show="!filtersOk" x-cloak>{{ __('Les filtres ne sont pas pris en charge par ce navigateur (utilisez Chrome, Edge ou Firefox).') }}</p>

    {{-- Formulaire --}}
    <form class="lv-studio-form" @submit.prevent="go()">
        <input x-model="form.title" class="lv-input" maxlength="100" placeholder="{{ __('Donnez un titre à votre live…') }}">
        <div class="lv-privacy">
            <button type="button" :class="{ on: form.privacy==='public' }" @click="form.privacy='public'"><svg class="lv-i lv-i-sm"><use href="#i-globe"/></svg> {{ __('Tout le monde') }}</button>
            <button type="button" :class="{ on: form.privacy==='friends' }" @click="form.privacy='friends'"><svg class="lv-i lv-i-sm"><use href="#i-users"/></svg> {{ __('Amis') }}</button>
            <button type="button" :class="{ on: form.privacy==='only_me' }" @click="form.privacy='only_me'"><svg class="lv-i lv-i-sm"><use href="#i-lock"/></svg> {{ __('Moi (test)') }}</button>
        </div>
        {{-- Jamais d'enregistrement sans l'accord de l'hôte : « Non » tant qu'il n'a pas choisi --}}
        <div class="lv-rec-ask" data-rec-option>
            <b>{{ __('Enregistrer ce live ?') }}</b>
            <div class="lv-privacy">
                <button type="button" :class="{ on: !form.record }" :aria-pressed="!form.record" @click="form.record=false">{{ __('Non') }}</button>
                <button type="button" :class="{ on: form.record }" :aria-pressed="form.record" @click="form.record=true" data-rec-yes><svg class="lv-i lv-i-sm"><use href="#i-record"/></svg> {{ __('Oui, enregistrer') }}</button>
            </div>
        </div>
        <div x-show="form.record" x-cloak class="lv-rec-details">
            <label class="lv-switch" data-allow-download><input type="checkbox" x-model="form.allow_download"> {{ __('Autoriser le téléchargement de la rediffusion') }}</label>
            <p class="text-xs opacity-70">{{ __('L\'enregistrement garde ce que vous diffusez (votre image et votre micro). Il reste privé tant que vous ne le rediffusez pas, puis il est effacé au bout de 7 jours.') }}</p>
        </div>
        <button type="button" class="lv-more-toggle" @click="more=!more" x-text="more ? '− Moins d\'options' : '+ Plus d\'options (objectif, mode lent, programmation)'"></button>
        <div x-show="more" x-cloak class="lv-more">
            <textarea x-model="form.description" rows="2" maxlength="500" class="lv-input" style="border-radius:.8rem" placeholder="{{ __('Description (optionnel)') }}"></textarea>
            <div class="grid grid-cols-2 gap-2">
                <input x-model="form.goal_amount" type="number" min="100" step="100" class="lv-input" placeholder="{{ __('Objectif cadeaux (XOF)') }}">
                <input x-model="form.goal_label" class="lv-input" maxlength="60" placeholder="{{ __('Intitulé de l\'objectif') }}">
            </div>
            <select x-model="form.slow_mode_seconds" class="lv-input"><option value="0">{{ __('Mode lent : désactivé') }}</option>@foreach(config('live.slow_mode_options') as $s)@if($s>0)<option value="{{ $s }}">{{ __('Mode lent :') }} {{ $s }} s</option>@endif @endforeach</select>
            <label class="lv-switch"><input type="checkbox" x-model="form.allow_comments"> {{ __('Commentaires') }}</label>
            <label class="lv-switch"><input type="checkbox" x-model="form.allow_reactions"> {{ __('Cœurs') }}</label>
            <label class="block text-xs opacity-80">{{ __('Programmer pour plus tard (optionnel)') }}<input x-model="form.scheduled_at" type="datetime-local" class="lv-input"></label>
        </div>
        <p x-show="err" x-text="err" class="text-sm" style="color:#fca5a5"></p>
        <button class="lv-go" :disabled="starting" x-text="form.scheduled_at ? 'Programmer le live' : 'GO LIVE'"></button>
    </form>

    <div class="lv-countdown" x-show="countdown>0" x-cloak><span :key="countdown" x-text="countdown"></span></div>
  </div>
</div>
@endsection
