@extends('layouts.app')
@section('title','Bibliothèque de sons')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <a href="{{ route('admin.dashboard') }}" class="text-sm text-primary">{{ __('← Administration') }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-2"><x-icon name="music" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Bibliothèque de sons') }}</h1>
    <p class="text-sm text-muted mb-4">{{ __('Les sons ajoutés ici apparaissent dans l\'onglet « Bibliothèque » pour tous les membres, qui peuvent tourner un reel avec. N\'ajoutez que des sons dont vous détenez les droits ou libres de droits, et notez leur source.') }}</p>
    @if(session('success'))<div class="mb-4 p-3 rounded-xl bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="mb-4 p-3 rounded-xl bg-red-50 text-red-800 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('admin.sound-library.store') }}" enctype="multipart/form-data" class="card card-body mb-6 space-y-3">
        @csrf
        <h2 class="font-bold">{{ __('Ajouter un son') }}</h2>
        <div><label class="input-label">{{ __('Fichier audio ou vidéo (tous formats, 300 Mo au plus)') }}</label><input type="file" name="file" required class="input w-full" accept="audio/*,video/*"></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="input-label">{{ __('Titre') }}</label><input type="text" name="title" value="{{ old('title') }}" required maxlength="80" class="input w-full"></div>
            <div><label class="input-label">{{ __('Artiste') }}</label><input type="text" name="artist" value="{{ old('artist') }}" maxlength="80" class="input w-full" placeholder="{{ __('Attasa') }}"></div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="input-label">{{ __('Catégorie') }}</label><select name="category" class="input w-full"><option value="">—</option>@foreach(\App\Models\Sound::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(old('category') === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="input-label">{{ __('Source / licence') }}</label><input type="text" name="license_note" value="{{ old('license_note') }}" required maxlength="200" class="input w-full" placeholder="{{ __('Création Attasa, CC0…') }}"></div>
        </div>
        <button class="btn btn-primary">{{ __('Ajouter à la bibliothèque') }}</button>
    </form>

    @forelse($sounds as $s)
    <div class="card card-body mb-3 flex items-center gap-3">
        <div class="min-w-0 flex-1">
            <b class="block truncate">{{ $s->title }}</b>
            <span class="text-sm text-muted">{{ $s->artist }}{{ $s->category_label ? ' · '.$s->category_label : '' }} · {{ $s->license_note }}</span>
            <span class="block text-xs {{ $s->status === 'failed' ? '' : 'text-muted' }}" @if($s->status === 'failed') style="color:#dc2626" @endif>
                @if($s->status === 'ready'){{ $s->uses_count }} vidéo(s) · {{ floor($s->duration / 60) }}:{{ str_pad($s->duration % 60, 2, '0', STR_PAD_LEFT) }}
                @elseif($s->status === 'processing') Conversion en cours…
                @else Échec : {{ $s->error }} @endif
            </span>
            @if($s->status === 'ready')<audio src="{{ $s->audio_url }}" controls preload="none" class="w-full mt-2"></audio>@endif
        </div>
        <form method="POST" action="{{ route('admin.sound-library.destroy', $s) }}" onsubmit="return confirm('Retirer ce son de la bibliothèque ?')">@csrf @method('DELETE')<button class="btn btn-secondary text-sm" style="color:#dc2626">{{ __('Retirer') }}</button></form>
    </div>
    @empty
    <p class="text-center text-muted py-8">{{ __('La bibliothèque est vide.') }}</p>
    @endforelse
    <div class="mt-4">{{ $sounds->links() }}</div>
</div>
@endsection
