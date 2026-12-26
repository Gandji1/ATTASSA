@extends('layouts.app')
@section('no_bottom_nav', '1')
@section('title','Messages')
@section('content')
<div class="wa">
    @include('messages._liste', ['actif' => null])
    {{-- Aucune conversation ouverte (grand écran) --}}
    <div class="wa-accueil hidden md:flex">
        <x-icon name="message" class="w-20 h-20 text-muted" />
        <h3 class="text-xl font-bold">{{ __('Vos messages') }}</h3>
        <p class="text-muted text-sm">{{ __('Envoyez des messages privés à vos amis et votre famille') }}</p>
        <button type="button" class="btn-primary px-6" @click="window.dispatchEvent(new Event('nouvelle-conversation'))">{{ __('Nouvelle conversation') }}</button>
    </div>
</div>
@endsection
