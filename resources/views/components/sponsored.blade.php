{{-- Élément sponsorisé inséré dans le fil. $sponsored = résultat de AdService::pickForFeed() --}}
@php
    $kind = $sponsored['kind'];
    $id   = $kind === 'ad' ? $sponsored['ad']->id : $sponsored['boost']->id;
@endphp
<div class="sponsored-item" data-ad-kind="{{ $kind }}" data-ad-id="{{ $id }}">
@if($kind === 'boost')
    <div class="card !pb-0 overflow-hidden">
        <p class="text-xs text-muted px-4 pt-3">{{ __('Sponsorisé') }}</p>
        @include('components.post-card', ['post' => $sponsored['post']])
        @if($sponsored['boost']->whatsapp_number)
        <a href="{{ route('boosts.whatsapp', $sponsored['boost']) }}" target="_blank" rel="nofollow noopener" class="boost-whatsapp"><x-icon name="whatsapp" class="w-5 h-5" /> {{ __('Écrire sur WhatsApp') }}</a>
        @endif
    </div>
@else
    @php
        $ad = $sponsored['ad'];
        $media = $ad->media[0] ?? null;
        $isVideo = $media && preg_match('/\.(mp4|webm)$/i', $media);
        $advertiser = $ad->adSet->campaign->user;
    @endphp
    <article class="card overflow-hidden">
        <div class="flex items-center gap-3 mb-3">
            <img src="{{ $advertiser->avatar_url ?? asset('images/default-avatar.svg') }}" class="avatar avatar-md" alt="" loading="lazy">
            <div><p class="font-semibold text-sm">{{ $advertiser->full_name }}</p><p class="text-xs text-muted">{{ __('Sponsorisé') }}</p></div>
        </div>
        @if($ad->body)<p class="text-sm mb-3">{{ $ad->body }}</p>@endif
        @if($media)
            <a href="{{ route('ads.click', ['kind'=>'ad','id'=>$ad->id]) }}" rel="nofollow noopener" target="_blank" class="block -mx-4 mb-3">
                @if($isVideo)<video src="{{ media_url($media) }}" class="w-full max-h-[480px] object-cover" muted playsinline controls preload="metadata"></video>
                @else<img src="{{ media_url($media) }}" alt="{{ $ad->headline }}" class="w-full max-h-[480px] object-cover" loading="lazy">@endif
            </a>
        @endif
        <div class="flex items-center justify-between gap-3">
            <p class="font-bold">{{ $ad->headline }}</p>
            @if($ad->destination_url)
            <a href="{{ route('ads.click', ['kind'=>'ad','id'=>$ad->id]) }}" rel="nofollow noopener" target="_blank" class="btn-primary text-sm px-4 py-2">{{ $ad->cta_button ?: 'En savoir plus' }}</a>
            @endif
        </div>
    </article>
@endif
</div>
