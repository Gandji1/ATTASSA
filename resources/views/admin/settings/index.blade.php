{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Paramètres du site')
@section('content')
@php $titres = ['general'=>'Général','security'=>'Sécurité','media'=>'Médias','monetization'=>'Monétisation','moderation'=>'Modération','email'=>'E-mail']; @endphp
<div class="max-w-4xl mx-auto px-4 py-6" x-data="{msg:'', err:''}">
    <h1 class="text-2xl font-bold mb-6">⚙️ Paramètres du site</h1>

    <form id="settings-form" class="space-y-5" @submit.prevent="
        msg=''; err='';
        fetch('{{ route('admin.settings.update') }}',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json','X-HTTP-Method-Override':'PUT'},body:new FormData($el)})
        .then(r=>r.json().then(d=>{ if(!r.ok) throw new Error(d.message||'Erreur'); msg='Paramètres enregistrés.'; }))
        .catch(e=>err=e.message)">

        @forelse($settings as $groupe => $lignes)
        <div class="card">
            <h2 class="font-bold mb-3">{{ $titres[$groupe] ?? ucfirst($groupe) }}</h2>
            <div class="space-y-3">
                @foreach($lignes as $s)
                <div class="grid sm:grid-cols-2 gap-2 items-center">
                    <label class="text-sm" for="set-{{ $s->key }}">
                        {{ $s->label ?: $s->key }}
                        <span class="block text-xs text-muted">{{ $s->key }}</span>
                    </label>
                    @if($s->type === 'boolean')
                        <select id="set-{{ $s->key }}" name="settings[{{ $s->key }}]" class="input-field">
                            <option value="1" @selected((string) $s->value === '1')>Activé</option>
                            <option value="0" @selected((string) $s->value !== '1')>Désactivé</option>
                        </select>
                    @elseif($s->type === 'integer')
                        <input id="set-{{ $s->key }}" type="number" name="settings[{{ $s->key }}]" value="{{ $s->value }}" class="input-field">
                    @elseif($s->type === 'text')
                        <textarea id="set-{{ $s->key }}" name="settings[{{ $s->key }}]" rows="3" class="input-field">{{ $s->value }}</textarea>
                    @else
                        <input id="set-{{ $s->key }}" type="text" name="settings[{{ $s->key }}]" value="{{ $s->value }}" class="input-field">
                    @endif
                </div>
                @endforeach
            </div>
        </div>
        @empty
        <div class="card text-center text-muted py-10">Aucun paramètre enregistré.</div>
        @endforelse

        <div class="flex items-center gap-3">
            <button class="btn-primary">Enregistrer les paramètres</button>
            <span x-show="msg" x-text="msg" class="text-sm" style="color:#16a34a"></span>
            <span x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></span>
        </div>
    </form>

    {{-- Annonce système --}}
    <div class="card mt-8" x-data="{msg:'', err:''}">
        <h2 class="font-bold mb-3">📢 Diffuser une annonce</h2>
        <form class="space-y-3" @submit.prevent="
            msg=''; err='';
            fetch('{{ route('admin.announcements.store') }}',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'},body:new FormData($el)})
            .then(r=>r.json().then(d=>{ if(!r.ok) throw new Error(d.message||'Erreur'); msg='Annonce diffusée.'; $el.reset(); }))
            .catch(e=>err=e.message)">
            <input name="title" class="input-field w-full" placeholder="Titre de l'annonce" maxlength="100" required>
            <textarea name="content" rows="3" class="input-field w-full" placeholder="Message affiché à tous les membres" maxlength="1000" required></textarea>
            <select name="type" class="input-field w-full">
                <option value="info">Information</option>
                <option value="warning">Avertissement</option>
                <option value="danger">Urgent</option>
            </select>
            <div class="flex items-center gap-3">
                <button class="btn-primary">Diffuser</button>
                <span x-show="msg" x-text="msg" class="text-sm" style="color:#16a34a"></span>
                <span x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></span>
            </div>
        </form>
    </div>
</div>
@endsection
