@extends('layouts.app')
@section('title','Appel')
{{-- Pendant un appel, rien ne doit recouvrir les boutons micro / raccrocher / caméra --}}
@section('no_bottom_nav', '1')
@push('head')<style>.js-invite-bas,[data-economie-prompt]{display:none!important}</style>@endpush
@section('content')
<div class="fixed inset-0 z-[500] overflow-y-auto flex flex-col bg-black" x-data="callRoom({ id: {{ $call->id }}, type: '{{ $call->type }}', roomToken: @js($roomToken), duo: @js(! $isRoom && $call->conversation?->type === 'private'), initiator: @js(! $isRoom && $call->initiator_id === auth()->id() && $call->status === 'ringing'), answer: @js($repondre ?? false) })">
    <div class="w-full max-w-5xl m-auto p-4">
        <div class="text-center mb-4">
            <p class="text-white text-sm opacity-80" x-text="statusLabel"></p>
            <p x-show="error" x-cloak class="text-sm mt-2" style="color:#fca5a5" x-text="error"></p>
        </div>

        {{-- Tuiles vidéo (remplies par LiveKit) --}}
        <div x-ref="stage" class="lk-stage" x-show="status!=='ended'"></div>
        <div x-ref="audio" style="display:none"></div>

        <button x-show="audioBlocked" x-cloak @click="enableAudio()" class="btn btn-primary mx-auto block mt-3"><span class="inline-flex items-center gap-2"><x-icon name="volume" class="w-5 h-5" /> {{ __('Activer le son') }}</span></button>

        <div class="flex items-center justify-center gap-6 mt-6" x-show="status!=='ended' && status!=='error'" x-cloak>
            <button @click="toggleMute()" :class="muted?'bg-red-500':'bg-gray-700'" class="w-14 h-14 rounded-full flex items-center justify-center text-white text-xl transition" :title="muted?'Réactiver le micro':'Couper le micro'">
                <span x-show="!muted"><x-icon name="mic" class="w-6 h-6" /></span><span x-show="muted" x-cloak><x-icon name="mic-off" class="w-6 h-6" /></span>
            </button>
            <button @click="hangup()" class="w-16 h-16 rounded-full bg-red-600 flex items-center justify-center text-white text-2xl hover:bg-red-700 transition" title="{{ __('Raccrocher') }}" aria-label="{{ __('Raccrocher') }}"><x-icon name="phone-hangup" class="w-7 h-7" /></button>
            @if($call->type === 'video')
            <button @click="toggleVideo()" :class="videoOff?'bg-red-500':'bg-gray-700'" class="w-14 h-14 rounded-full flex items-center justify-center text-white text-xl transition" title="{{ __('Caméra') }}">
                <span x-show="!videoOff"><x-icon name="video" class="w-6 h-6" /></span><span x-show="videoOff" x-cloak><x-icon name="video-off" class="w-6 h-6" /></span>
            </button>
            @endif
            <button @click="shareScreen()" :class="sharing?'bg-blue-600':'bg-gray-700'" class="w-14 h-14 rounded-full flex items-center justify-center text-white text-xl transition hidden sm:flex" title="{{ __('Partager l\'écran') }}" aria-label="{{ __('Partager l\'écran') }}"><x-icon name="monitor" class="w-6 h-6" /></button>
        </div>

        <div x-show="status==='ended' || status==='error'" x-cloak class="text-center mt-6">
            <p class="text-white text-xl mb-4" x-show="status==='ended'">
                <span x-text="endReason==='declined' ? trad('Appel refusé') : (endReason==='missed' ? trad('Pas de réponse') : trad('Appel terminé'))"></span>
                <template x-if="duration>0"><span> • <span x-text="durationFormatted"></span></span></template>
            </p>
            <a href="{{ $call->conversation_id ? route('messages.show', $call->conversation_id) : '/' }}" class="btn btn-primary">{{ __('Retour') }}</a>
        </div>
    </div>
</div>
@endsection
