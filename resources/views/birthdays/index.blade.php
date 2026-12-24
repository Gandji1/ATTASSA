@extends('layouts.app')
@section('title','Anniversaires')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="cake" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Anniversaires') }}</h1>

    @if($isMyBirthday)
    <div class="card card-body mb-6 text-center border-2" style="border-color:var(--c-primary)">
        <p class="text-4xl mb-2"><x-icon name="sparkles" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </p>
        <h2 class="font-bold text-lg">Joyeux anniversaire {{ auth()->user()->first_name }} !</h2>
        @forelse($myWishes as $w)
        <div class="flex items-start gap-3 text-left mt-3 p-3 bg-surface rounded-xl">
            <img src="{{ $w->sender->avatar_url }}" class="avatar avatar-sm" alt="">
            <div class="min-w-0"><a href="{{ $w->sender->profile_url }}" class="font-semibold text-sm hover:underline">{{ $w->sender->full_name }}</a>
            <p class="text-sm text-muted">{{ $w->message }}</p></div>
        </div>
        @empty
        <p class="text-sm text-muted mt-2">{{ __('Vos amis seront prévenus. Les vœux reçus apparaîtront ici.') }}</p>
        @endforelse
    </div>
    @endif

    @if($todayBirthdays->count())
    <div class="card card-body mb-6 border-2" style="border-color:var(--c-primary)">
        <h2 class="font-bold text-lg mb-4 flex items-center gap-2"><x-icon name="sparkles" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Aujourd\'hui') }}</h2>
        <div class="space-y-4">
            @foreach($todayBirthdays as $user)
            @php $wished = in_array($user->id, $wishedIds); @endphp
            <div class="flex items-center gap-3 flex-wrap" x-data="{open:false, sent:@js($wished), msg:@js("Joyeux anniversaire {$user->first_name} ! 🎂🎉 Que cette nouvelle année t'apporte plein de bonheur et de succès !")}">
                <img src="{{ $user->avatar_url }}" class="avatar avatar-md" alt="">
                <div class="flex-1 min-w-0">
                    <a href="{{ $user->profile_url }}" class="font-semibold hover:underline">{{ $user->full_name }}</a>
                    @if($user->birth_date)<p class="text-sm text-muted">{{ $user->birth_date->age }} ans aujourd'hui</p>@endif
                </div>
                <div class="flex gap-2">
                    <span x-show="sent" x-cloak class="text-sm text-green-600 self-center"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Vœux envoyés') }}</span>
                    <button x-show="!sent" x-on:click="open=!open" class="btn-accent text-xs py-1.5 px-3" data-wish-open><x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Souhaiter') }}</button>
                </div>
                <div x-show="open && !sent" x-cloak class="w-full p-3 bg-surface rounded-lg space-y-2">
                    <textarea x-model="msg" maxlength="500" rows="3" class="input-field w-full" data-wish-text></textarea>
                    <button class="btn-primary text-xs" data-wish-send x-on:click="act('{{ route('birthdays.wish', $user) }}','POST',{message:msg}).then(()=>{sent=true;open=false;toast('Vœux envoyés par message privé 🎂','success')})">{{ __('Envoyer') }}</button>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    @if($upcomingBirthdays->count())
    <div class="card card-body mb-6">
        <h2 class="font-bold mb-4"><x-icon name="calendar" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Prochainement') }}</h2>
        <div class="space-y-3">
            @foreach($upcomingBirthdays as $user)
            <div class="flex items-center gap-3">
                <img src="{{ $user->avatar_url }}" class="avatar avatar-sm">
                <div class="flex-1">
                    <a href="{{ $user->profile_url }}" class="font-semibold text-sm hover:underline">{{ $user->full_name }}</a>
                    @if($user->birth_date)
                    <p class="text-xs text-muted">
                        {{ $user->birth_date->copy()->year(now()->year)->isPast()
                            ? $user->birth_date->copy()->year(now()->year + 1)->diffForHumans()
                            : $user->birth_date->copy()->year(now()->year)->diffForHumans()
                        }}
                    </p>
                    @endif
                </div>
                <span class="text-sm font-semibold text-primary">
                    {{ $user->birth_date?->format('d M') }}
                </span>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    @if($todayBirthdays->isEmpty() && $upcomingBirthdays->isEmpty() && ! $isMyBirthday)
    <div class="card text-center py-12">
        <p class="text-4xl mb-4"><x-icon name="cake" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </p>
        <p class="text-muted">{{ __('Aucun anniversaire dans les 30 prochains jours.') }}</p>
    </div>
    @endif
</div>
@endsection
