@extends('layouts.app')
@section('title', __('Messages importants'))
@section('content')
<div class="max-w-2xl mx-auto p-3">
    <div class="flex items-center gap-2 mb-3">
        <a href="{{ route('messages.index') }}" class="wa-bouton" aria-label="{{ __('Retour aux messages') }}"><x-icon name="arrow-left" class="w-5 h-5" /></a>
        <h1 class="text-xl font-bold">{{ __('Messages importants') }}</h1>
    </div>
    @forelse($messages as $m)
        @php($autre = $m->conversation->type === 'private' ? $m->conversation->participants->firstWhere('id','!=',auth()->id()) : null)
        <a href="{{ route('messages.show', $m->conversation_id) }}?msg={{ $m->id }}" class="card flex gap-3 p-3 mb-2">
            <img src="{{ $m->sender->avatar_url }}" alt="" class="avatar avatar-md">
            <span class="flex-1 min-w-0">
                <span class="flex justify-between gap-2 text-sm"><strong class="truncate">{{ $m->sender_id === auth()->id() ? __('Vous') : $m->sender->full_name }} · {{ $autre?->full_name ?? $m->conversation->name }}</strong><span class="text-xs text-muted flex-shrink-0">{{ $m->created_at->format('d/m/Y H:i') }}</span></span>
                <span class="block text-sm break-words">{{ \Illuminate\Support\Str::limit(\App\Services\Messaging\Messagerie::apercu($m), 200) }}</span>
            </span>
        </a>
    @empty
        <p class="text-center text-muted p-8">{{ __('Aucun message important. Appuyez longuement sur un message puis « Marquer important ».') }}</p>
    @endforelse
    {{ $messages->links() }}
</div>
@endsection
