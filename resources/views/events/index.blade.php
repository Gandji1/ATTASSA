@extends('layouts.app')
@section('title','Événements')
@section('content')
@php
    $tabs = ['upcoming' => [__('À découvrir'), $upcoming], 'going' => ['J\'y vais', $going], 'interested' => [__('Intéressé(e)'), $interested], 'invited' => [__('Invitations'), $invited], 'mine' => [__('Organisés par moi'), $mine], 'past' => [__('Passés'), $past]];
    $default = $invited->isNotEmpty() ? 'invited' : 'upcoming';
@endphp
<div class="max-w-4xl mx-auto px-4 py-6" x-data="{tab: @js(array_keys($tabs)).includes(location.hash.slice(1)) ? location.hash.slice(1) : '{{ $default }}'}" x-on:hashchange.window="if(@js(array_keys($tabs)).includes(location.hash.slice(1))) tab = location.hash.slice(1)">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-bold">{{ __('Événements') }}</h1>
        <a href="{{ route('events.create') }}" class="btn-primary">{{ __('+ Créer un événement') }}</a>
    </div>
    <div class="tab-nav mb-4 overflow-x-auto">
        @foreach($tabs as $k => [$label, $list])
        <a href="#{{ $k }}" class="tab-item whitespace-nowrap" :class="tab==='{{ $k }}' && 'active'">{{ $label }}@if($k !== 'upcoming' && $list->count()) ({{ $list->count() }})@endif</a>
        @endforeach
    </div>
    @foreach($tabs as $k => [$label, $list])
    <div x-show="tab==='{{ $k }}'" x-cloak class="grid md:grid-cols-2 gap-4">
        @forelse($list as $e)
        <a href="{{ route('events.show', $e) }}" class="card p-0 overflow-hidden hover:shadow-card-hover transition block {{ $e->is_cancelled ? 'opacity-60' : '' }}">
            <img src="{{ $e->cover_url }}" alt="" class="w-full h-32 object-cover">
            <div class="p-3">
                <p class="text-xs font-semibold text-primary">{{ $e->starts_at->translatedFormat('D d M · H:i') }}@if($e->is_cancelled) · <span class="text-red-600">{{ __('ANNULÉ') }}</span>@endif</p>
                <p class="font-bold">{{ $e->title }}</p>
                <p class="text-xs text-muted">{{ $e->type === 'online' ? 'En ligne' : ($e->location_name ? $e->location_name : '') }} · {{ $e->going_count }} participant(s)@if($e->needsTicket()) · 🎟️ {{ number_format((float) $e->ticket_price, 0, ',', ' ') }} XOF @endif</p>
            </div>
        </a>
        @empty
        <x-empty span="col-span-full" icon="📅" :title="__('Aucun événement ici')" :text="__('Organisez un moment avec vos amis : anniversaire, concert, rencontre…')" :href="route('events.create')" :action="__('Créer un événement')"/>
        @endforelse
    </div>
    @endforeach
</div>
@endsection
