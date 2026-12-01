{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Démarrer un live')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6" x-data="{err:'', key:'', liveId:null}">
    <a href="{{ route('lives.index') }}" class="text-sm text-primary">← Lives</a>
    <h1 class="text-2xl font-bold mt-2 mb-4">Démarrer un live</h1>

    <form class="card card-body space-y-3" x-show="!liveId" @submit.prevent="
        fetch('/live',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json','Content-Type':'application/json'},
        body:JSON.stringify(Object.fromEntries(new FormData($el)))})
        .then(r=>r.json().then(d=>{ if(!r.ok) throw new Error(d.message||'Erreur'); liveId=d.live_id; key=d.stream_key; }))
        .catch(e=>err=e.message)">
        <div><label class="input-label">Titre</label>
            <input name="title" class="input w-full" maxlength="100" placeholder="De quoi allez-vous parler ?"></div>
        <div><label class="input-label">Description</label>
            <textarea name="description" rows="3" maxlength="500" class="textarea w-full"></textarea></div>
        <div><label class="input-label">Qui peut regarder ?</label>
            <select name="privacy" class="select w-full">
                <option value="public">Tout le monde</option>
                <option value="friends">Mes amis</option>
                <option value="only_me">Moi uniquement (test)</option>
            </select></div>
        <div><label class="input-label">Programmer (optionnel)</label>
            <input type="datetime-local" name="scheduled_at" class="input w-full"></div>
        <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
        <button class="btn btn-primary w-full">🔴 Créer le live</button>
    </form>

    <div x-show="liveId" x-cloak class="card card-body space-y-3">
        <h2 class="text-lg font-bold">Votre live est prêt</h2>
        <p class="text-sm text-muted">Copiez cette clé dans votre logiciel de diffusion (OBS, Streamlabs…), puis ouvrez la page du live.</p>
        <div><label class="input-label">Clé de diffusion</label>
            <input class="input w-full" :value="key" readonly onclick="this.select()"></div>
        <a class="btn btn-primary w-full" :href="'/live/'+liveId">Ouvrir mon live</a>
    </div>
</div>
@endsection
