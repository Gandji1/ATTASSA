@extends('layouts.app')
@section('title', $listing ? "Modifier l'annonce" : 'Vendre un article')
@section('content')
@php $editing = (bool) $listing; @endphp
<div class="max-w-2xl mx-auto px-4 py-6">
    <a href="{{ $editing ? route('marketplace.show', $listing) : route('marketplace.index') }}" class="text-sm text-primary">← {{ $editing ? "Retour à l'annonce" : 'Marketplace' }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-4">{{ $editing ? "Modifier l'annonce" : 'Vendre un article' }}</h1>
    <form id="sell-form" class="card card-body space-y-3" enctype="multipart/form-data"
          data-action="{{ $editing ? route('marketplace.update', $listing) : route('marketplace.store') }}">
        @if($editing)
        <div>
            <label class="input-label">Photos actuelles (cochez pour retirer)</label>
            <div class="flex flex-wrap gap-2">
                @foreach($listing->images as $img)
                <label class="relative block w-20 h-20 rounded overflow-hidden border" style="border-color:var(--c-border)">
                    <img src="{{ $img->thumbnail_url ?: '/images/placeholder.svg' }}" alt="" class="w-full h-full object-cover">
                    @if($img->isVideo())<span class="absolute bottom-0 right-0 text-xs px-1" style="background:rgba(0,0,0,.65);color:#fff"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $img->duration }}s</span>@endif
                    <input type="checkbox" name="remove_images[]" value="{{ $img->id }}" class="absolute top-1 left-1" title="Retirer cette photo">
                </label>
                @endforeach
            </div>
        </div>
        @endif
        <div>
            <label class="input-label">{{ $editing ? 'Ajouter des photos ou une vidéo' : 'Photos (1 à 10) et vidéo courte' }}</label>
            <label class="photo-drop" x-data="{files:[]}" @change="files=[...$event.target.files].slice(0,10).map(f=>({url:URL.createObjectURL(f), video:f.type.startsWith('video/')}))">
                <input type="file" name="images[]" accept="image/*,video/mp4,video/quicktime,video/webm" multiple {{ $editing ? '' : 'required' }} class="sr-only">
                <template x-if="!files.length"><span class="flex flex-col items-center gap-1 text-muted"><span class="text-3xl"><x-icon name="camera" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span class="font-semibold text-sm" style="color:var(--c-text)">Ajouter des photos</span><span class="text-xs">Touchez pour choisir (jusqu'à 10)</span><span class="text-xs">Une vidéo est acceptée : seules les 15 premières secondes sont gardées</span></span></template>
                <div class="grid grid-cols-4 gap-2 w-full" x-show="files.length"><template x-for="f in files"><div class="relative"><template x-if="!f.video"><img :src="f.url" class="aspect-square w-full object-cover rounded-lg" alt=""></template><template x-if="f.video"><video :src="f.url" class="aspect-square w-full object-cover rounded-lg" muted playsinline></video></template><span x-show="f.video" class="absolute bottom-1 right-1 text-xs px-1 rounded" style="background:rgba(0,0,0,.65);color:#fff"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> 15s max</span></div></template></div>
            </label>
        </div>
        <div><label class="input-label">Titre</label><input name="title" maxlength="100" required class="input w-full" value="{{ $listing?->title }}" placeholder="Ex. : iPhone 13, 128 Go"></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="input-label">Prix (XOF)</label><input name="price" type="number" min="0" required class="input w-full" value="{{ $listing ? (int) $listing->price : '' }}"></div>
            <div><label class="input-label">Catégorie</label><select name="category" required class="select w-full">@foreach($categories as $k=>$l)<option value="{{ $k }}" @selected($listing?->category === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="input-label">État</label><select name="condition" class="select w-full"><option value="">—</option>@foreach($conditions as $k=>$l)<option value="{{ $k }}" @selected($listing?->condition === $k)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="input-label">Lieu</label><input name="location_name" maxlength="100" class="input w-full" value="{{ $listing?->location_name }}" placeholder="Ville, quartier"></div>
        </div>
        @if($groups->count())
        <div><label class="input-label">Publier dans un groupe (optionnel)</label>
            <select name="group_id" class="select w-full"><option value="">Marketplace public</option>@foreach($groups as $g)<option value="{{ $g->id }}" @selected($listing?->group_id === $g->id)>{{ $g->name }}</option>@endforeach</select></div>
        @endif
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="price_negotiable" value="1" @checked($listing?->price_negotiable)> Prix négociable (autorise les offres)</label>
        <div><label class="input-label">Description</label><textarea name="description" rows="5" maxlength="3000" class="textarea w-full">{{ $listing?->description }}</textarea></div>
        <p id="sell-error" class="text-sm" style="color:#dc2626"></p>
        <button id="sell-submit" class="btn btn-primary w-full">{{ $editing ? 'Enregistrer les modifications' : "Publier l'annonce" }}</button>
    </form>
</div>
@push('scripts')
<script>
document.getElementById('sell-form').addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.target, err = document.getElementById('sell-error'), btn = document.getElementById('sell-submit');
    const fd = new FormData(form);
    if (!fd.has('price_negotiable')) fd.append('price_negotiable', '0');
    @if($editing) fd.append('_method', 'PUT'); @endif
    err.textContent = ''; btn.disabled = true;
    try {
        const r = await fetch(form.dataset.action, {method:'POST', headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}, body:fd});
        const d = await r.json().catch(() => ({}));
        if (r.ok) location.href = '/marketplace/' + d.listing_id + @js($editing ? '' : '?publiee=1');
        else err.textContent = (d.errors ? Object.values(d.errors).flat()[0] : null) || d.message || 'Erreur lors de l\'enregistrement.';
    } finally { btn.disabled = false; }
});
</script>
@endpush
@endsection
