@extends('layouts.app')
@section('no_back', true)
@section('title','Reels')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between gap-3 mb-4">
        <h1 class="text-2xl font-bold">{{ __('Reels') }}</h1>
        <div class="flex items-center gap-2">
            <a href="{{ route('sounds.index') }}" class="btn btn-secondary"><x-icon name="music" class="w-4 h-4" /> {{ __('Sons') }}</a>
            <a href="{{ route('reels.create') }}" class="btn btn-primary">{{ __('+ Créer un reel') }}</a>
        </div>
    </div>
    {{-- Où trouver les outils de création (masquable) --}}
    <div class="card card-body mb-4 text-sm" data-reels-tips x-data="{ open: (() => { try { return localStorage.getItem('reelsTips2') !== '1'; } catch { return true; } })() }" x-show="open" x-cloak>
        <div class="flex items-start justify-between gap-3">
            <p class="font-semibold">{{ __('Nouveau dans les reels') }}</p>
            <button type="button" class="text-muted" aria-label="{{ __('Masquer') }}" @click="open = false; try { localStorage.setItem('reelsTips2', '1') } catch {}"><x-icon name="x" class="w-4 h-4" /></button>
        </div>
        <ul class="mt-2 space-y-1 text-muted">
            <li><a href="{{ route('reels.create') }}" class="text-primary font-semibold">{{ __('Créer un reel') }}</a> {{ __(': filtres, texte avec polices et animations, autocollants, qualité HD ou Full HD.') }}</li>
            <li><b>{{ __('Duo et Collage') }}</b> {{ __(': sous chaque reel, touchez « Créer avec ce reel ».') }}</li>
            <li><a href="{{ route('sounds.index') }}" class="text-primary font-semibold">{{ __('Sons') }}</a> {{ __(': découvrez les sons, ou importez les vôtres (audio, vidéo, enregistrement) dans « Mes sons ».') }}</li>
            <li><b>{{ __('Répondre par une vidéo') }}</b> {{ __(': dans les commentaires, menu « ⋯ » d\'un commentaire.') }}</li>
        </ul>
    </div>
    <div class="tab-nav mb-4">
        @foreach(['all' => 'Pour vous', 'friends' => 'Amis', 'mine' => 'Mes reels'] as $k => $l)
        <a href="{{ route('reels.index', $k === 'all' ? [] : ['tab' => $k]) }}" class="tab-item {{ $tab === $k ? 'active' : '' }}">{{ __($l) }}</a>
        @endforeach
    </div>

    @foreach($drafts ?? [] as $dr)
    <div class="card card-body mb-4 flex items-center gap-3 text-sm" @if($dr->status === 'processing') x-data x-init="setTimeout(() => location.reload(), 8000)" @endif>
        @if($dr->status === 'processing')
            <div class="rounded-full animate-spin shrink-0" style="width:1.6rem;height:1.6rem;border:3px solid #e5e7eb;border-top-color:var(--c-primary)"></div>
            <span class="flex-1">Montage de votre {{ ['duet' => 'duo', 'stitch' => 'collage', 'sound' => 'reel avec ce son', 'normal' => 'reel'][$dr->mode] ?? 'reel' }} en cours… Il sera publié automatiquement.</span>
        @else
            <span class="flex-1" style="color:#dc2626">Le montage de votre {{ ['duet' => 'duo', 'stitch' => 'collage', 'sound' => 'reel avec ce son', 'normal' => 'reel'][$dr->mode] ?? 'reel' }} a échoué : {{ $dr->error ?: 'réessayez avec une autre vidéo.' }}</span>
            <a href="{{ route('reels.create') }}" class="text-primary font-semibold">{{ __('Réessayer') }}</a>
        @endif
    </div>
    @endforeach

    @forelse($reels as $reel)
        @if($loop->iteration === 4 && ! empty($sponsored))
        <div class="mb-5">@include('components.sponsored', ['sponsored' => $sponsored])</div>
        @endif
        @if($reel->post)
        <div class="mb-5" id="reel-{{ $reel->id }}">
            @include('components.post-card', ['post' => $reel->post])
            @include('reels._meta', ['reel' => $reel])
        </div>
        @endif
    @empty
    <div class="card card-body text-center py-14">
        <div class="text-5xl mb-3"><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
        <p class="font-semibold">{{ __('Aucun reel ici pour l\'instant') }}</p>
        <p class="text-muted text-sm mb-4">{{ __('Publiez une courte vidéo pour lancer le mouvement.') }}</p>
        <a href="{{ route('reels.create') }}" class="btn btn-primary mx-auto">{{ __('Créer un reel') }}</a>
    </div>
    @endforelse
    <div class="mt-6">{{ $reels->links() }}</div>
</div>
@if(! empty($sponsored))
<script>
(function(){
    const seen=new Set();
    const obs=new IntersectionObserver(es=>es.forEach(e=>{const el=e.target;
        if(e.isIntersecting&&e.intersectionRatio>=0.5){el._t=setTimeout(()=>{const k=el.dataset.adKind+el.dataset.adId;if(seen.has(k))return;seen.add(k);
            fetch('/ads/'+el.dataset.adKind+'/'+el.dataset.adId+'/impression',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'}});obs.unobserve(el)},1000);}
        else clearTimeout(el._t);}),{threshold:[0.5]});
    document.querySelectorAll('.sponsored-item').forEach(el=>obs.observe(el));
})();
</script>
@endif
@endsection
