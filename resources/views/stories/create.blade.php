@extends('layouts.app')
@section('title','Créer une story')
@section('content')
<div class="max-w-md mx-auto px-4 py-6" x-data="{type:'photo', bg:'#e8590c', fg:'#ffffff', text:'', preview:null, busy:false, err:''}">
    <h1 class="text-2xl font-bold mb-1">Créer une story</h1>
    <p class="text-muted text-sm mb-5">Visible 24 h, puis conservée dans votre archive.</p>

    <div class="flex gap-2 mb-4">
        <button type="button" class="btn-ghost flex-1" :class="type==='photo'&&'ring-2 ring-primary'" @click="type='photo'"><x-icon name="camera" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Photo</button>
        <button type="button" class="btn-ghost flex-1" :class="type==='video'&&'ring-2 ring-primary'" @click="type='video'"><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Vidéo</button>
        <button type="button" class="btn-ghost flex-1" :class="type==='text'&&'ring-2 ring-primary'" @click="type='text'"><x-icon name="pencil" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Texte</button>
    </div>

    <form class="space-y-3" enctype="multipart/form-data"
          @submit.prevent="busy=true;err='';const fd=new FormData($event.target);fd.set('type',type);fetch('{{ route('stories.store') }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:fd}).then(async r=>{const d=await r.json();if(r.ok){location='{{ route('feed.index') }}'}else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}}).catch(()=>{err='Réseau indisponible';busy=false})">
        <div x-show="type!=='text'">
            <input type="file" name="media" :disabled="type==='text'" :accept="type==='video'?'video/mp4,video/webm,video/quicktime':'image/*'" class="input-field"
                   @change="const f=$event.target.files[0];preview=f?URL.createObjectURL(f):null">
            <template x-if="preview&&type==='photo'"><img :src="preview" class="mt-3 rounded-xl max-h-80 mx-auto"></template>
            <template x-if="preview&&type==='video'"><video :src="preview" class="mt-3 rounded-xl max-h-80 mx-auto" controls></video></template>
        </div>
        <div x-show="type==='text'" class="rounded-2xl p-6 min-h-[16rem] flex items-center justify-center" :style="`background:${bg}`">
            <textarea name="text_content" x-model="text" :disabled="type!=='text'" maxlength="500" rows="4" placeholder="Écrivez quelque chose…" class="w-full bg-transparent text-center text-xl font-bold outline-none resize-none" :style="`color:${fg}`"></textarea>
        </div>
        <div x-show="type==='text'" class="flex items-center gap-3 text-sm">
            <label>Fond <input type="color" name="background_color" x-model="bg"></label>
            <label>Texte <input type="color" name="text_color" x-model="fg"></label>
        </div>
        <textarea x-show="type!=='text'" :disabled="type==='text'" name="text_content" maxlength="500" rows="2" placeholder="Légende (optionnelle)" class="input-field"></textarea>
        <select name="privacy" class="input-field">
            <option value="friends">Mes amis</option><option value="public">Public</option><option value="only_me">Moi uniquement</option>
        </select>
        <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
        <button class="btn-primary w-full py-3" :disabled="busy" x-text="busy?'Publication…':'Publier ma story'"></button>
    </form>
</div>
@endsection
