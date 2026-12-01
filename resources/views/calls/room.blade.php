@extends('layouts.app')
@section('title','Appel vidéo')
@section('content')
<div class="h-screen flex items-center justify-center bg-black" x-data="webrtcCall({{ $call->id }}, '{{ $call->type }}')">
    <div class="w-full max-w-4xl mx-auto p-4">
        {{-- Durée & statut --}}
        <div class="text-center mb-4">
            <p class="text-white text-sm opacity-70" x-text="status==='connecting'?'Connexion…':status==='ringing'?'Appel en cours…':status==='active'?'En communication '+formattedDuration:'Appel terminé'"></p>
        </div>
        {{-- Vidéos --}}
        <div class="relative">
            <video x-ref="remoteVideo" autoplay playsinline class="w-full rounded-2xl bg-gray-900" style="min-height:400px"></video>
            <video x-ref="localVideo" autoplay playsinline muted class="absolute bottom-4 right-4 w-40 rounded-xl border-2 border-white shadow-xl"></video>
        </div>
        {{-- Contrôles --}}
        <div class="flex items-center justify-center gap-6 mt-6" x-show="status!=='ended'">
            <button @click="toggleMute()" :class="muted?'bg-red-500':'bg-gray-700'" class="w-14 h-14 rounded-full flex items-center justify-center text-white text-xl transition">
                <span x-text="muted?'🔇':'🎤'"></span>
            </button>
            <button @click="endCall()" class="w-16 h-16 rounded-full bg-red-600 flex items-center justify-center text-white text-2xl hover:bg-red-700 transition">📵</button>
            @if($call->type === 'video')
            <button @click="toggleVideo()" :class="videoOff?'bg-red-500':'bg-gray-700'" class="w-14 h-14 rounded-full flex items-center justify-center text-white text-xl transition">
                <span x-text="videoOff?'📵':'📹'"></span>
            </button>
            @endif
        </div>
        {{-- Appel terminé --}}
        <div x-show="status==='ended'" x-cloak class="text-center mt-6">
            <p class="text-white text-xl mb-4">Appel terminé • <span x-text="formattedDuration"></span></p>
            <a href="/" class="btn-primary">Retour à l'accueil</a>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('webrtcCallPage', () => {
        return {
            init() {
                this.$nextTick(() => { this.call(); });
            }
        };
    });
});
</script>
@endpush
