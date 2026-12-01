@extends('layouts.app')
@section('title','Créer une page')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">Créer une page</h1>
    <div class="card space-y-4">
        <form onsubmit="event.preventDefault();fetch('/pages',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({name:this.name.value,category:this.category.value,description:this.description.value})}).then(r=>r.json()).then(d=>window.location='/pages/'+d.slug)">
            <div class="space-y-4">
                <div><label class="text-sm font-medium text-muted mb-1 block">Nom de la page *</label><input type="text" name="name" class="input-field" required></div>
                <div><label class="text-sm font-medium text-muted mb-1 block">Catégorie *</label>
                    <select name="category" class="input-field" required><option value="">Choisir…</option><option>Entreprise locale</option><option>Artiste / Musicien</option><option>Marque / Produit</option><option>Personnalité publique</option><option>ONG / Association</option><option>Media / Actualités</option><option>Éducation</option><option>Restaurant / Bar</option><option>Autre</option></select>
                </div>
                <div><label class="text-sm font-medium text-muted mb-1 block">Description</label><textarea name="description" class="textarea-field" rows="3"></textarea></div>
                <button type="submit" class="btn-primary w-full py-3">Créer la page</button>
            </div>
        </form>
    </div>
</div>
@endsection
