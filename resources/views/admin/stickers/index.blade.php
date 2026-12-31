@extends('layouts.app')
@section('title','Stickers et GIF')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <a href="{{ route('admin.dashboard') }}" class="text-sm text-primary">{{ __('← Administration') }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-2"><x-icon name="smile" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Stickers et GIF') }}</h1>
    <p class="text-sm text-muted mb-4">{{ __('Un pack à 0 F est offert à tous. Un pack payant s\'achète une fois avec le portefeuille et reste au membre. N\'ajoutez que des images dont vous détenez les droits.') }}</p>
    @if($errors->any())<div class="mb-4 p-3 rounded-xl bg-red-50 text-red-800 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('admin.stickers.store') }}" class="card card-body mb-6 flex flex-wrap items-end gap-3">
        @csrf
        <div class="flex-1 min-w-[10rem]"><label class="input-label">{{ __('Nouveau pack') }}</label><input type="text" name="name" required maxlength="60" class="input w-full" placeholder="{{ __('Nom du pack') }}"></div>
        <div class="w-32"><label class="input-label">{{ __('Prix (XOF)') }}</label><input type="number" name="price" value="0" min="0" max="100000" required class="input w-full"></div>
        <button class="btn btn-primary">{{ __('Créer') }}</button>
    </form>

    @foreach($packs as $p)
    <div class="card card-body mb-4">
        <form method="POST" action="{{ route('admin.stickers.update', $p) }}" class="flex flex-wrap items-end gap-3">
            @csrf @method('PUT')
            <div class="flex-1 min-w-[10rem]"><label class="input-label">{{ __('Nom du pack') }}</label><input type="text" name="name" value="{{ $p->name }}" required maxlength="60" class="input w-full"></div>
            <div class="w-32"><label class="input-label">{{ __('Prix (XOF)') }}</label><input type="number" name="price" value="{{ $p->price }}" min="0" max="100000" required class="input w-full"></div>
            <label class="flex items-center gap-2 text-sm py-2"><input type="checkbox" name="is_active" value="1" @checked($p->is_active)> {{ __('Proposé') }}</label>
            <button class="btn btn-secondary">{{ __('Enregistrer') }}</button>
        </form>
        <p class="text-xs text-muted mt-2">{{ $p->stickers->count() }} {{ __('image(s)') }} · {{ (int) ($ventes[$p->id]->nombre ?? 0) }} {{ __('achat(s)') }} · {{ number_format((float) ($ventes[$p->id]->total ?? 0), 0, ',', ' ') }} XOF</p>
        <div class="flex flex-wrap gap-2 mt-3">
            @foreach($p->stickers as $s)
            <form method="POST" action="{{ route('admin.stickers.destroy', $s) }}" onsubmit="return confirm('{{ __('Retirer cette image du pack ?') }}')" class="relative">
                @csrf @method('DELETE')
                <img src="{{ $s->url }}" alt="{{ $s->label }}" loading="lazy" class="w-16 h-16 object-contain rounded-lg bg-hover">
                <button class="absolute -top-1 -right-1 w-5 h-5 rounded-full bg-red-600 text-white text-xs leading-none" aria-label="{{ __('Retirer') }}">×</button>
            </form>
            @endforeach
        </div>
        <form method="POST" action="{{ route('admin.stickers.add', $p) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 mt-3">
            @csrf
            <input type="file" name="files[]" multiple required accept="image/png,image/jpeg,image/webp,image/gif" class="input flex-1 min-w-[12rem]">
            <button class="btn btn-secondary">{{ __('Ajouter des images') }}</button>
        </form>
    </div>
    @endforeach
</div>
@endsection
