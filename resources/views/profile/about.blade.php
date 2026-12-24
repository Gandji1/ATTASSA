@extends('layouts.app')
@section('title', $profile->full_name.' — À propos')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    @include('profile._mini')
    <div class="card card-body space-y-5">
        <h2 class="text-xl font-bold border-b pb-3" style="border-color:var(--c-border)">À propos de {{ $profile->first_name }}</h2>

        @if($profile->bio)
        <div>
            <p class="text-muted text-sm font-semibold uppercase tracking-wide mb-1">{{ __('Bio') }}</p>
            <p>{{ $profile->bio }}</p>
        </div>
        @endif

        @if($profile->current_city || $profile->hometown)
        <div>
            <p class="text-muted text-sm font-semibold uppercase tracking-wide mb-2">{{ __('Lieu') }}</p>
            @if($profile->current_city)
            <div class="flex items-center gap-2 text-sm mb-1"><span><x-icon name="home" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ __('Habite à') }} <strong>{{ $profile->current_city }}</strong></span></div>
            @endif
            @if($profile->hometown)
            <div class="flex items-center gap-2 text-sm"><span><x-icon name="map-pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ __('Originaire de') }} <strong>{{ $profile->hometown }}</strong></span></div>
            @endif
        </div>
        @endif

        @if($profile->website)
        <div>
            <p class="text-muted text-sm font-semibold uppercase tracking-wide mb-1">{{ __('Site web') }}</p>
            <a href="{{ $profile->website }}" target="_blank" rel="noopener" class="text-accent hover:underline text-sm">{{ $profile->website }}</a>
        </div>
        @endif

        @if($profile->relationship_status)
        <div class="flex items-center gap-2 text-sm">
            <span><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>{{ $profile->relationship_status }}</span>
        </div>
        @endif

        @if($profile->birth_date)
        <div class="flex items-center gap-2 text-sm">
            <span><x-icon name="cake" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>Né(e) le {{ $profile->birth_date->format('d F Y') }}</span>
        </div>
        @endif

        @if($profile->created_at)
        <div class="flex items-center gap-2 text-sm text-muted">
            <span><x-icon name="calendar" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span>Membre depuis {{ $profile->created_at->format('F Y') }}</span>
        </div>
        @endif

        {{-- Travail & Études --}}
        @if(isset($workEdu) && $workEdu->count())
        <div>
            <p class="text-muted text-sm font-semibold uppercase tracking-wide mb-3">{{ __('Parcours') }}</p>
            <div class="space-y-3">
                @foreach($workEdu as $entry)
                <div class="flex items-start gap-3">
                    <span class="text-xl flex-shrink-0 mt-0.5"><x-icon :name="$entry->type === 'work' ? 'briefcase' : 'graduation'" class="w-4 h-4" /></span>
                    <div>
                        <p class="font-semibold">{{ $entry->organization }}</p>
                        @if($entry->position_or_degree)<p class="text-sm text-muted">{{ $entry->position_or_degree }}</p>@endif
                        @if($entry->start_date)
                        <p class="text-xs text-muted">
                            {{ $entry->start_date->format('Y') }} — {{ $entry->is_current ? "Présent" : ($entry->end_date?->format('Y') ?? '') }}
                        </p>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
