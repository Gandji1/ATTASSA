@extends('layouts.app')
@section('title','Créer un groupe')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">Créer un groupe</h1>
    <div class="card card-body">
        <form onsubmit="event.preventDefault();fetch('/groups',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({name:this.name.value,privacy:this.privacy.value,description:this.description.value,category:this.category.value})}).then(r=>r.json()).then(d=>window.location='/groups/'+d.slug)" class="space-y-4">
            <div><label class="text-sm font-medium text-muted mb-1 block">Nom du groupe *</label><input type="text" name="name" class="input-field" required placeholder="Nom de votre groupe"></div>
            <div><label class="text-sm font-medium text-muted mb-1 block">Confidentialité</label>
                <select name="privacy" class="input-field"><option value="public">🌍 Public — Visible par tous</option><option value="private">🔒 Privé — Sur invitation/demande</option><option value="secret">🕵️ Secret — Invisible dans la recherche</option></select>
            </div>
            <div><label class="text-sm font-medium text-muted mb-1 block">Catégorie</label><input type="text" name="category" class="input-field" placeholder="Musique, Sport, Technologie…"></div>
            <div><label class="text-sm font-medium text-muted mb-1 block">Description</label><textarea name="description" class="textarea-field" rows="4" placeholder="De quoi parle ce groupe ?"></textarea></div>
            <button type="submit" class="btn-primary w-full py-3">Créer le groupe</button>
        </form>
    </div>
</div>
@endsection
