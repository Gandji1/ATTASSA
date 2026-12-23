@php $photo = $listing->images->first()?->thumbnail_url; @endphp
<a href="{{ route('marketplace.show', $listing) }}" class="card card-flush overflow-hidden block hover:shadow-md transition">
    <div class="bg-hover" style="aspect-ratio:1/1">
        <img src="{{ $photo ?: '/images/placeholder.svg' }}" alt="{{ $listing->title }}" loading="lazy" class="w-full h-full {{ $photo ? 'object-cover' : 'object-contain' }}">
    </div>
    <div class="p-3">
        <div class="font-extrabold text-primary">{{ number_format((float) $listing->price, 0, ',', ' ') }} {{ $listing->currency ?: 'XOF' }}</div>
        <div class="text-sm font-medium truncate">{{ $listing->title }}</div>
        @if($listing->location_name)<div class="text-xs text-muted truncate"><x-icon name="map-pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $listing->location_name }}</div>@endif
    </div>
</a>
