@auth
@php
    $__annonces = \Illuminate\Support\Facades\Cache::remember('announcements.active.v2', 60, fn () => \App\Models\SystemAnnouncement::active()->with('feedPost.media')->latest()->limit(5)->get()->all());
    if ($__annonces) {
        $__masquees = \App\Models\AnnouncementDismissal::where('user_id', auth()->id())->whereIn('announcement_id', collect($__annonces)->pluck('id'))->pluck('announcement_id')->all();
        $__annonces = array_values(array_filter($__annonces, fn ($a) => !in_array($a->id, $__masquees, true)));
    }
    $__cls = ['info' => 'alert-info', 'success' => 'alert-success', 'warning' => 'alert-warning', 'danger' => 'alert-error'];
@endphp
@foreach($__annonces as $a)
<div class="alert {{ $__cls[$a->type] ?? 'alert-info' }} m-4 flex items-start gap-3" data-announcement="{{ $a->id }}" x-data="{open:true}" x-show="open">
    <span><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
    <div class="flex-1">
        <strong>{{ $a->title }}</strong>
        <div class="text-sm whitespace-pre-line">{{ $a->content }}</div>
        @php
            $__medias = $a->feedPost?->media;
            $__m = $__medias?->firstWhere('type', 'image') ?? $__medias?->first();
            // Sur le fil, la même annonce est montrée en grand juste en dessous : ici une vignette suffit
            $__taille = ! empty($epingle) && (int) $epingle->attachable_id === $a->id ? 'max-h-24' : 'max-h-48';
        @endphp
        @if($__m)
        {{-- La photo (ou la vidéo) de l'annonce se voit dans le bandeau, sur toutes les pages --}}
        <a href="{{ route('posts.show', $a->feedPost->id) }}" class="block mt-2" data-announcement-media>
            @if($__m->type === 'video' && ! $__m->thumbnail_url)
            <video src="{{ $__m->url }}#t=0.1" preload="metadata" muted playsinline class="rounded-lg {{ $__taille }}" style="max-width:100%"></video>
            @else
            <img src="{{ $__m->thumbnail_url ?: $__m->url }}" alt="{{ $a->title }}" loading="lazy"
                 class="rounded-lg {{ $__taille }} w-auto object-cover" style="max-width:100%">
            @endif
        </a>
        @endif
    </div>
    @if($a->type !== 'danger')
    <button type="button" class="text-lg leading-none" aria-label="{{ __('Masquer') }}" x-on:click="open=false; window.act('{{ route('announcements.dismiss', $a->id) }}','POST',null,{silent:true})">&times;</button>
    @endif
</div>
@endforeach
@endauth
