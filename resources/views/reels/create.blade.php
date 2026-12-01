{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Créer un reel')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6" x-data="{apercu:null, err:'', envoi:false}">
    <a href="{{ route('reels.index') }}" class="text-sm text-primary">← Reels</a>
    <h1 class="text-2xl font-bold mt-2 mb-4">Créer un reel</h1>

    <form class="card card-body space-y-3" enctype="multipart/form-data" @submit.prevent="
        envoi=true; err='';
        fetch('{{ route('reels.store') }}',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'},body:new FormData($el)})
        .then(r=>r.json().then(d=>{ if(!r.ok) throw new Error(d.message||'Erreur'); location.href='/reels'; }))
        .catch(e=>{ err=e.message; envoi=false; })">

        <div>
            <label class="input-label">Vidéo verticale (MP4, 200 Mo max, 3 min max)</label>
            <input type="file" name="video" accept="video/mp4,video/quicktime,video/webm" required class="input w-full"
                   @change="apercu = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
        </div>

        <div x-show="apercu" x-cloak class="aspect-9-16 bg-black rounded-lg overflow-hidden" style="max-height:24rem">
            <video :src="apercu" controls class="w-full h-full object-contain"></video>
        </div>

        <div><label class="input-label">Légende</label>
            <textarea name="content" rows="3" maxlength="2000" class="textarea w-full" placeholder="Ajoutez une légende, des #hashtags…"></textarea></div>

        <div class="grid grid-cols-2 gap-3">
            <div><label class="input-label">Titre de la musique</label><input name="audio_name" class="input w-full" maxlength="255"></div>
            <div><label class="input-label">Artiste</label><input name="audio_artist" class="input w-full" maxlength="255"></div>
        </div>

        <div><label class="input-label">Qui peut voir ce reel ?</label>
            <select name="privacy" class="select w-full">
                <option value="public">Tout le monde</option>
                <option value="friends">Mes amis</option>
                <option value="only_me">Moi uniquement</option>
            </select></div>

        <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
        <button class="btn btn-primary w-full" :disabled="envoi" x-text="envoi ? 'Envoi en cours…' : 'Publier le reel'"></button>
    </form>
</div>
@endsection
