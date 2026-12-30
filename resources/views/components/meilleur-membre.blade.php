{{-- Meilleur membre de la semaine : choisi et publié par le système, visible quelques heures puis retiré. --}}
@php $distinction = app(\App\Services\MeilleurMembre::class)->aAfficher(auth()->user()); @endphp
@if($distinction)
<section class="card overflow-hidden mb-4" data-meilleur-membre x-data x-show="Date.now() < {{ $distinction->visible_until->getTimestamp() * 1000 }}"
         style="background:linear-gradient(135deg,var(--c-primary-d),var(--c-primary),var(--c-grad-a));color:#fff;border:0">
    <a href="{{ url('/'.$distinction->user->username) }}" class="flex items-center gap-4 p-4" style="color:#fff">
        <img src="{{ $distinction->user->avatar_url }}" alt="" class="rounded-full object-cover flex-shrink-0" style="width:4.5rem;height:4.5rem;border:3px solid #fff">
        <span class="min-w-0">
            <span class="block text-xs font-bold uppercase tracking-wide opacity-95">🏆 {{ __('Meilleur membre de la semaine') }}</span>
            <span class="block text-lg font-extrabold leading-tight truncate">{{ $distinction->user->full_name }}</span>
            <span class="block text-sm opacity-95">{{ __(':vues vues · :minutes minutes regardées', ['vues' => number_format($distinction->views, 0, ',', ' '), 'minutes' => number_format(intdiv($distinction->seconds, 60), 0, ',', ' ')]) }}</span>
            <span class="block text-sm underline font-semibold mt-1">{{ __('Voir son profil') }}</span>
        </span>
    </a>
</section>
@endif
