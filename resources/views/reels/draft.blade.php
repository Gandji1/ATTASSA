@extends('layouts.app')
@section('title', 'Montage de votre reel')
@section('content')
<div class="max-w-xl mx-auto px-4 py-10" x-data="reelDraft(@js(route('reels.draft.status', $draft)), @js($draft->status))">
    <div class="card card-body text-center py-12" x-show="status==='processing'">
        <div class="mx-auto mb-4 rounded-full animate-spin" style="width:3rem;height:3rem;border:4px solid #e5e7eb;border-top-color:var(--c-primary)"></div>
        <p class="font-semibold text-lg">Montage de votre {{ ['duet' => 'duo', 'stitch' => 'collage', 'sound' => 'reel avec ce son', 'normal' => 'reel'][$draft->mode] ?? 'reel' }}…</p>
        <p class="text-muted text-sm mt-1">{{ __('Cela prend quelques secondes à quelques minutes. Vous pouvez quitter cette page : vous serez prévenu quand il sera publié.') }}</p>
        <a href="{{ route('reels.index', ['tab' => 'mine']) }}" class="text-primary text-sm mt-4 inline-block">{{ __('Retour à mes reels') }}</a>
    </div>
    <div class="card card-body text-center py-12" x-show="status==='failed'" x-cloak>
        <p class="font-semibold text-lg" style="color:#dc2626">{{ __('Le montage a échoué') }}</p>
        <p class="text-muted text-sm mt-1" x-text="error || @js($draft->error) || 'Réessayez avec une autre vidéo.'"></p>
        <a href="{{ route('reels.create') }}" class="btn btn-primary mx-auto mt-4">{{ __('Créer un autre reel') }}</a>
    </div>
    <div class="card card-body text-center py-12" x-show="status==='done'" x-cloak><p class="font-semibold">{{ __('C\'est publié ! Ouverture…') }}</p></div>
</div>
@endsection
