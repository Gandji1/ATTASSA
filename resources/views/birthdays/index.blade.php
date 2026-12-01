@extends('layouts.app')
@section('title','Anniversaires')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">🎂 Anniversaires</h1>

    @if($todayBirthdays->count())
    <div class="card mb-6 border-2" style="border-color:var(--c-primary)">
        <h2 class="font-bold text-lg mb-4 flex items-center gap-2">🎉 Aujourd'hui</h2>
        <div class="space-y-4">
            @foreach($todayBirthdays as $user)
            <div class="flex items-center gap-3">
                <img src="{{ $user->avatar_url }}" class="avatar avatar-md">
                <div class="flex-1">
                    <a href="{{ $user->profile_url }}" class="font-semibold hover:underline">{{ $user->full_name }}</a>
                    @if($user->birth_date)<p class="text-sm text-muted">{{ $user->birth_date->age }} ans aujourd'hui 🎈</p>@endif
                </div>
                <div class="flex gap-2">
                    <button onclick="window.location='{{ route('messages.index') }}?userId={{ $user->id }}'" class="btn-accent text-xs py-1.5 px-3">💬 Souhaiter</button>
                    <button onclick="document.getElementById('birthday-post-{{ $user->id }}').classList.toggle('hidden')" class="btn-ghost text-xs py-1.5 px-3">📝 Publication</button>
                </div>
            </div>
            {{-- Suggestion de publication d'anniversaire --}}
            <div id="birthday-post-{{ $user->id }}" class="hidden mt-2 p-3 bg-surface rounded-lg">
                <p class="text-sm font-medium mb-2">Suggestion :</p>
                <p class="text-sm text-muted italic">"Joyeux anniversaire {{ $user->first_name }} ! 🎂🎉 Que cette nouvelle année t'apporte plein de bonheur et de succès !"</p>
                <button onclick="const content=this.previousElementSibling.textContent.trim();fetch('/posts',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({content,privacy:'friends'})}).then(()=>alert('Publication envoyée !'))" class="btn-primary text-xs mt-2">Publier</button>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    @if($upcomingBirthdays->count())
    <div class="card mb-6">
        <h2 class="font-bold mb-4">📅 Prochainement</h2>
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

    @if($todayBirthdays->isEmpty() && $upcomingBirthdays->isEmpty())
    <div class="card text-center py-12">
        <p class="text-4xl mb-4">🎂</p>
        <p class="text-muted">Aucun anniversaire dans les 30 prochains jours.</p>
    </div>
    @endif
</div>
@endsection
