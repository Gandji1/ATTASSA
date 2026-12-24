{{-- Grille des rediffusions : $replays (collection de Live prêts) --}}
@if($replays->count())
<div class="lv-grid">
    @foreach($replays as $r)
    <a href="{{ route('lives.replay', $r) }}" class="lv-card-grid" @if($r->replay_thumb_url) style="background-image:url('{{ $r->replay_thumb_url }}')" @else style="background-image:linear-gradient(160deg,#1e293b,#4c1d95)" @endif>
        <span class="lv-card-replay"><svg class="lv-i lv-i-sm lv-i-fill"><use href="#i-play"/></svg> {{ __('REDIFFUSION') }}</span>
        <span class="lv-card-count"><svg class="lv-i lv-i-sm"><use href="#i-eye"/></svg> {{ number_format($r->total_viewers) }}</span>
        @unless($r->replay_thumb_url)<img src="{{ $r->user->avatar_url }}" class="lv-card-avatar" alt="">@endunless
        <div class="lv-card-info">
            <b>{{ $r->title ?: 'Live de '.$r->user->first_name }}</b>
            <small>{{ $r->user->full_name }} · {{ gmdate($r->replay_duration >= 3600 ? 'G:i:s' : 'i:s', (int) $r->replay_duration) }} · {{ $r->ended_at?->diffForHumans() }}</small>
        </div>
    </a>
    @endforeach
</div>
@else
<div class="card card-body text-center py-14">
    <svg class="lv-i lv-i-xl mx-auto mb-3"><use href="#i-play"/></svg>
    <p class="font-semibold">{{ __('Aucune rediffusion pour le moment') }}</p>
    <p class="text-muted text-sm">{{ __('Les lives enregistrés par leur hôte apparaissent ici quand ils sont terminés.') }}</p>
</div>
@endif
