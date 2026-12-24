@extends('layouts.app')
@section('title', Str::limit($post['content'] ?? 'Publication', 60))
@section('content')
<div class="max-w-xl mx-auto px-4 py-6">
    <a href="javascript:history.back()" class="flex items-center gap-2 text-muted text-sm mb-4 hover:text-primary transition">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        {{ __('Retour') }}
    </a>
    @include('components.post-card', ['post' => $post])
    @php $boostWa = \App\Models\PostBoost::where('post_id', $post['id'] ?? $post->id)->where('status', 'active')->whereNotNull('whatsapp_number')->first(); @endphp
    @if($boostWa)
    <a href="{{ route('boosts.whatsapp', $boostWa) }}" target="_blank" rel="nofollow noopener" class="boost-whatsapp rounded-xl" style="margin-top:-.25rem"><x-icon name="whatsapp" class="w-5 h-5" /> {{ __('Écrire sur WhatsApp') }} <span class="text-[11px] font-normal opacity-80">{{ __('· Sponsorisé') }}</span></a>
    @endif
</div>
@endsection
