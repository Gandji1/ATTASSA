{{-- Carte « objet publié » dans le fil : annonce Marketplace, offre d'emploi, avis sur une page, événement.
     Toute la carte est un lien vers la page de l'objet. --}}
@props(['post'])
@php
$obj = $post->attachable;
$num = fn ($n) => number_format((float) $n, 0, ',', ' ');
$tone = ['listing' => ['🛍️', __('Marketplace'), '#f97316'], 'job' => ['💼', __('Emploi'), '#2563eb'], 'review' => ['⭐', __('Avis'), '#eab308'], 'event' => ['📅', __('Événement'), '#9333ea']][$post->type] ?? ['🔗', '', '#64748b'];
@endphp
@if($obj)
<a href="{{ match($post->type) {
        'listing' => route('marketplace.show', $obj),
        'job'     => route('jobs.show', $obj),
        'review'  => $obj->page ? route('pages.reviews', $obj->page) : '#',
        'event'   => route('events.show', $obj),
        default   => '#' } }}"
   class="post-attachment block mx-4 my-2 border rounded-xl overflow-hidden hover:bg-hover transition" style="border-color:var(--c-border)" data-attachment="{{ $post->type }}">
    @if($post->type === 'listing')
        @php $img = $obj->images->first(); @endphp
        @if($img)<img src="{{ $img->thumbnail_url ?: $img->url }}" alt="{{ $obj->title }}" class="w-full max-h-80 object-cover" loading="lazy">@endif
        <div class="p-3">
            <div class="flex items-center gap-2 text-xs font-semibold" style="color:{{ $tone[2] }}"><x-icon :name="$tone[0]" class="inline-block w-4 h-4 align-[-0.2em]" /> À vendre sur Marketplace
                @if($obj->status === 'sold')<span class="badge badge-danger">{{ __('Vendu') }}</span>@elseif($obj->status === 'reserved')<span class="badge badge-warning">{{ __('Réservé') }}</span>@endif</div>
            <div class="font-bold mt-1">{{ $obj->title }}</div>
            <div class="text-lg font-black text-primary">{{ $num($obj->price) }} {{ $obj->currency ?? 'XOF' }}
                @if($obj->price_negotiable)<span class="badge badge-success align-middle text-[10px]">{{ __('Négociable') }}</span>@endif</div>
            @if($obj->location_name)<div class="text-xs text-muted mt-0.5"><x-icon name="map-pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $obj->location_name }}</div>@endif
            <div class="btn btn-primary btn-sm mt-2 inline-flex">{{ __('Voir l\'annonce') }}</div>
        </div>
    @elseif($post->type === 'job')
        <div class="p-3 flex items-start gap-3">
            <img src="{{ $obj->page?->avatar_url ?? '/images/default-page.svg' }}" class="w-12 h-12 rounded-lg object-cover flex-shrink-0" alt="" loading="lazy">
            <div class="min-w-0 flex-1">
                <div class="text-xs font-semibold" style="color:{{ $tone[2] }}"><x-icon :name="$tone[0]" class="inline-block w-4 h-4 align-[-0.2em]" /> Offre d'emploi{{ $obj->isOpen() ? '' : ' · fermée' }}</div>
                <div class="font-bold">{{ $obj->title }}</div>
                @if($obj->page)<div class="text-sm text-muted">{{ $obj->page->name }}</div>@endif
                <div class="flex flex-wrap gap-1.5 text-xs mt-1">
                    <span class="badge badge-muted">{{ \App\Http\Controllers\JobController::TYPES[$obj->type] ?? $obj->type }}</span>
                    @if($obj->is_remote)<span class="badge badge-success">{{ __('Télétravail') }}</span>@endif
                    @if($obj->location)<span class="badge badge-muted"><x-icon name="map-pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $obj->location }}</span>@endif
                    @if($obj->salary_min)<span class="badge badge-primary">{{ $num($obj->salary_min) }}@if($obj->salary_max)–{{ $num($obj->salary_max) }}@endif {{ $obj->salary_currency }}</span>@endif
                </div>
                <div class="btn btn-primary btn-sm mt-2 inline-flex">{{ __('Voir l\'offre') }}</div>
            </div>
        </div>
    @elseif($post->type === 'review')
        <div class="p-3 flex items-center gap-3">
            <img src="{{ $obj->page?->avatar_url ?? '/images/default-page.svg' }}" class="w-12 h-12 rounded-lg object-cover flex-shrink-0" alt="" loading="lazy">
            <div class="min-w-0 flex-1">
                <div class="text-xs font-semibold" style="color:{{ $tone[2] }}"><x-icon :name="$tone[0]" class="inline-block w-4 h-4 align-[-0.2em]" /> {{ __('Avis sur une page') }}</div>
                <div class="font-bold truncate">{{ $obj->page?->name }}</div>
                <div class="text-lg leading-none" aria-label="{{ $obj->rating }} sur 5"><span style="color:#eab308">{{ str_repeat('★', (int) $obj->rating) }}</span><span class="text-muted">{{ str_repeat('☆', 5 - (int) $obj->rating) }}</span></div>
            </div>
            <div class="btn btn-ghost btn-sm">{{ __('Voir les avis') }}</div>
        </div>
    @elseif($post->type === 'event')
        @if($obj->cover_photo)<img src="{{ $obj->cover_url }}" alt="{{ $obj->title }}" class="w-full max-h-64 object-cover" loading="lazy">@endif
        <div class="p-3">
            <div class="text-xs font-semibold" style="color:{{ $tone[2] }}"><x-icon :name="$tone[0]" class="inline-block w-4 h-4 align-[-0.2em]" /> Événement{{ $obj->is_cancelled ? ' · annulé' : '' }}</div>
            <div class="font-bold mt-0.5">{{ $obj->title }}</div>
            <div class="text-sm text-muted"><x-icon name="calendar" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $obj->starts_at?->translatedFormat('l j F Y \à H\hi') }}@if($obj->location_name) · <x-icon name="map-pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $obj->location_name }}@endif</div>
            <div class="text-xs text-muted mt-0.5">{{ (int) $obj->going_count }} participant(s) · {{ (int) $obj->interested_count }} intéressé(s)</div>
            <div class="btn btn-primary btn-sm mt-2 inline-flex">{{ __('Voir l\'événement') }}</div>
        </div>
    @endif
</a>
@endif
