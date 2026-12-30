@extends('layouts.app')
@section('title', __('Message aux membres'))
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <a href="{{ route('admin.users.index') }}" class="text-sm text-accent hover:underline">← {{ __('Gestion des utilisateurs') }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-1"><x-icon name="send" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Message aux membres') }}</h1>
    <p class="text-sm text-muted mb-5">{{ __('Chaque membre le reçoit dans sa messagerie, avec son propre nom.') }}@if($equipe) {{ __('Expéditeur') }} : <strong>{{ $equipe->full_name }}</strong>. {{ __('Les réponses arrivent dans la messagerie de ce compte.') }}@endif</p>

    <form method="POST" action="{{ route('admin.messages.store') }}" class="card card-body space-y-4" x-data="{ busy: false }"
          x-on:submit="if (busy || !confirm({{ \Illuminate\Support\Js::from(__('Envoyer ce message maintenant ? Il ne pourra pas être repris.')) }})) { $event.preventDefault() } else { busy = true }">
        @csrf
        <div>
            <label class="text-sm font-medium" for="msg-pays">{{ __('Destinataires') }}</label>
            <select id="msg-pays" name="country" class="input-field mt-1">
                <option value="">{{ __('Tous les membres') }} ({{ $tous }})</option>
                @foreach($pays as $iso => $n)<option value="{{ $iso }}" @selected(old('country', $choisi) === $iso)>{{ \App\Support\Pays::nom($iso) }} ({{ $n }})</option>@endforeach
            </select>
        </div>
        <div>
            <label class="text-sm font-medium" for="msg-texte">{{ __('Message') }}</label>
            <textarea id="msg-texte" name="content" rows="8" maxlength="2000" required class="input-field mt-1">{{ old('content') }}</textarea>
            @error('content')<p class="text-xs mt-1" style="color:#dc2626">{{ $message }}</p>@enderror
            <p class="text-xs text-muted mt-1">{{ __('Vous pouvez écrire {prenom}, {nom} ou {nom_complet} à l\'endroit où le nom du membre doit apparaître.') }}</p>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="greet" value="0"><input type="checkbox" name="greet" value="1" @checked(old('greet', '1') === '1')> {{ __('Commencer par « Bonjour Prénom, »') }}</label>
        <button type="submit" class="btn-primary" :disabled="busy">{{ __('Envoyer le message') }}</button>
    </form>

    @if($historique->isNotEmpty())
    <h2 class="font-bold mt-8 mb-2">{{ __('Messages envoyés') }}</h2>
    <div class="space-y-2">
        @foreach($historique as $d)
        <div class="card card-body py-3">
            <p class="text-xs text-muted">{{ $d->created_at->format('d/m/Y H:i') }} · {{ $d->author?->full_name ?? '—' }} · {{ $d->country ? \App\Support\Pays::nom($d->country) : __('Tous les membres') }} ·
                <strong>{{ $d->finished_at ? __('Envoyé à :n membres', ['n' => $d->sent]) : __('En cours : :n sur :total', ['n' => $d->sent, 'total' => $d->total]) }}</strong></p>
            <p class="text-sm mt-1" style="white-space:pre-line">{{ \Illuminate\Support\Str::limit($d->content, 280) }}</p>
        </div>
        @endforeach
    </div>
    @endif
</div>
@endsection
