@extends('layouts.app')
@section('title', $remixOf ? 'Remixer un reel' : 'Créer un reel')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6"
     x-data="{apercu:null, err:'', envoi:false, duration:0, thumbBlob:null,
        pick(e){ const f=e.target.files[0]; this.err=''; this.thumbBlob=null; this.duration=0; if(!f){this.apercu=null;return}
            this.apercu=URL.createObjectURL(f);
            const v=document.createElement('video'); v.preload='metadata'; v.muted=true; v.src=this.apercu;
            v.onloadedmetadata=()=>{ this.duration=Math.max(1,Math.round(v.duration)); if(v.duration>180){this.err='La vidéo dépasse 3 minutes.'} v.currentTime=Math.min(1, v.duration/2) };
            v.onseeked=()=>{ try{ const c=document.createElement('canvas'); c.width=v.videoWidth; c.height=v.videoHeight; c.getContext('2d').drawImage(v,0,0); c.toBlob(b=>this.thumbBlob=b,'image/jpeg',0.8) }catch(_){} };
            v.onerror=()=>{ this.err='Impossible de lire cette vidéo.' } },
        submit(el){ if(!this.duration){this.err='Choisissez une vidéo.';return} if(this.duration>180){this.err='La vidéo dépasse 3 minutes.';return}
            this.envoi=true; this.err=''; const fd=new FormData(el); fd.set('duration', this.duration); fd.set('allow_remix', el.allow_remix.checked?1:0); if(this.thumbBlob) fd.set('thumbnail', this.thumbBlob, 'thumb.jpg');
            fetch('{{ route('reels.store') }}',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'},body:fd})
              .then(r=>r.json().then(d=>{ if(!r.ok) throw new Error(d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur')); location.href=d.url; }))
              .catch(e=>{ this.err=e.message; this.envoi=false; }) } }">
    <a href="{{ route('reels.index') }}" class="text-sm text-primary">← Reels</a>
    <h1 class="text-2xl font-bold mt-2 mb-4">{{ $remixOf ? 'Remixer un reel' : 'Créer un reel' }}</h1>

    @if($remixOf)
    <div class="card card-body mb-3 text-sm flex items-center gap-3">
        <video src="{{ $remixOf->video_url }}#t=0.5" class="w-16 rounded" preload="metadata" muted></video>
        <span>Remix du reel de <strong>{{ $remixOf->user->full_name }}</strong>. Son auteur sera prévenu et son reel crédité sous le vôtre.</span>
    </div>
    @endif

    <form class="card card-body space-y-3" enctype="multipart/form-data" x-on:submit.prevent="submit($el)">
        @if($remixOf)<input type="hidden" name="original_reel_id" value="{{ $remixOf->id }}">@endif
        <div>
            <label class="input-label">Vidéo (MP4, MOV ou WebM — 200 Mo et 3 min maximum)</label>
            <input type="file" name="video" accept="video/mp4,video/quicktime,video/webm" required class="input w-full" x-on:change="pick($event)">
            <p class="text-xs text-muted mt-1" x-show="duration" x-cloak>Durée détectée : <span x-text="duration"></span> s</p>
        </div>
        <div x-show="apercu" x-cloak class="aspect-9-16 bg-black rounded-lg overflow-hidden" style="max-height:24rem"><video :src="apercu" controls class="w-full h-full object-contain"></video></div>
        <div><label class="input-label">Légende</label><textarea name="content" rows="3" maxlength="2000" class="textarea w-full" placeholder="Ajoutez une légende, des #hashtags, des @mentions…"></textarea></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="input-label">Titre de la musique</label><input name="audio_name" class="input w-full" maxlength="255"></div>
            <div><label class="input-label">Artiste</label><input name="audio_artist" class="input w-full" maxlength="255"></div>
        </div>
        <div><label class="input-label">Qui peut voir ce reel ?</label>
            <select name="privacy" class="select w-full"><option value="public">Tout le monde</option><option value="friends">Mes amis</option><option value="only_me">Moi uniquement</option></select></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_remix" checked> Autoriser les autres à remixer ce reel</label>
        <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
        <button class="btn btn-primary w-full" :disabled="envoi"><span x-text="envoi ? 'Publication…' : 'Publier'">Publier</span></button>
    </form>
</div>
@endsection
