{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Vendre un article')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <a href="{{ route('marketplace.index') }}" class="text-sm text-primary">← Marketplace</a>
    <h1 class="text-2xl font-bold mt-2 mb-4">Vendre un article</h1>
    <form id="sell-form" class="card card-body space-y-3" enctype="multipart/form-data">
        <div><label class="input-label">Photos (1 à 10)</label><input type="file" name="images[]" accept="image/*" multiple required class="input w-full"></div>
        <div><label class="input-label">Titre</label><input name="title" maxlength="100" required class="input w-full" placeholder="Ex. : iPhone 13, 128 Go"></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="input-label">Prix (XOF)</label><input name="price" type="number" min="0" required class="input w-full"></div>
            <div><label class="input-label">Catégorie</label><select name="category" required class="select w-full">@foreach($categories as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div><label class="input-label">État</label><select name="condition" class="select w-full">@foreach($conditions as $k=>$l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div><label class="input-label">Lieu</label><input name="location_name" class="input w-full" placeholder="Ville, quartier"></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="price_negotiable" value="1"> Prix négociable</label>
        <div><label class="input-label">Description</label><textarea name="description" rows="5" maxlength="3000" class="textarea w-full"></textarea></div>
        <p id="sell-error" class="text-sm" style="color:#dc2626"></p>
        <button class="btn btn-primary w-full">Publier l'annonce</button>
    </form>
</div>
@push('scripts')
<script>
document.getElementById('sell-form').addEventListener('submit', async e => {
    e.preventDefault();
    const fd = new FormData(e.target);
    if (!fd.has('price_negotiable')) fd.append('price_negotiable', '0');
    const r = await fetch('/marketplace', {method:'POST', headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,'Accept':'application/json'}, body:fd});
    const d = await r.json().catch(() => ({}));
    if (r.ok) location.href = '/marketplace/' + d.listing_id;
    else document.getElementById('sell-error').textContent = d.message || 'Erreur lors de la publication.';
});
</script>
@endpush
@endsection
