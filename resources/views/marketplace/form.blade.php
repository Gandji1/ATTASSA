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
            <label class="input-label">{{ __('Photos actuelles (cochez pour retirer)') }}</label>
            <div class="flex flex-wrap gap-2">
                @foreach($listing->images as $img)
                <label class="relative block w-20 h-20 rounded overflow-hidden border" style="border-color:var(--c-border)">
                    <img src="{{ $img->thumbnail_url ?: '/images/placeholder.svg' }}" alt="" class="w-full h-full object-cover">
                    @if($img->isVideo())<span class="absolute bottom-0 right-0 text-xs px-1" style="background:rgba(0,0,0,.65);color:#fff"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $img->duration }}s</span>@endif
                    <input type="checkbox" name="remove_images[]" value="{{ $img->id }}" class="absolute top-1 left-1" title="{{ __('Retirer cette photo') }}">
                </label>
                @endforeach
            </div>
        </div>
        @endif
        <div>
            <label class="input-label">{{ $editing ? 'Ajouter des photos ou des vidéos' : 'Photos et vidéos (1 à 10)' }}</label>
            <div x-data="listingMedia(10, 0)" class="listing-media">
                {{-- Champ de choix (sans nom) : chaque choix s'ajoute à la sélection ; le champ nommé ci-dessous porte la sélection complète à l'envoi --}}
                <input type="file" x-ref="picker" accept="image/*,video/mp4,video/quicktime,video/webm" multiple class="hidden" @change="add($event)">
                <input type="file" name="images[]" x-ref="input" multiple {{ $editing ? '' : 'required' }} class="sr-only" tabindex="-1" aria-hidden="true">
                {{-- Rien de choisi : zone d'ajout --}}
                <button type="button" x-show="!items.length" @click="pick()" class="photo-drop w-full" style="cursor:pointer">
                    <span class="flex flex-col items-center gap-1 text-muted"><span class="text-3xl"><x-icon name="camera" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span><span class="font-semibold text-sm" style="color:var(--c-text)">{{ __('Ajouter des photos ou des vidéos') }}</span><span class="text-xs">{{ __('Touchez pour choisir plusieurs fichiers à la fois (jusqu\'à 10) ; vous pourrez en ajouter d\'autres ensuite') }}</span><span class="text-xs">{{ __('Une vidéo est acceptée : seules les 15 premières secondes sont gardées') }}</span></span>
                </button>
                {{-- Sélection : grand aperçu, puis bande de vignettes en bas --}}
                <div x-show="items.length" x-cloak>
                    <div class="relative rounded-xl overflow-hidden" style="background:#000;aspect-ratio:4/3">
                        <template x-for="(it,i) in items" :key="it.key">
                            <div x-show="sel===i" class="absolute inset-0 flex items-center justify-center">
                                <template x-if="!it.video"><img :src="it.url" class="w-full h-full object-contain" alt=""></template>
                                <template x-if="it.video"><video :src="it.url" class="w-full h-full object-contain" controls muted playsinline preload="metadata"></video></template>
                            </div>
                        </template>
                        <span class="absolute top-2 left-2 text-xs px-2 py-1 rounded-full" style="background:rgba(0,0,0,.65);color:#fff"><span x-text="(sel+1)+' / '+items.length"></span><span x-show="sel===0"> {{ __('· Couverture') }}</span></span>
                        <span x-show="items[sel] && items[sel].video" class="absolute top-2 right-2 text-xs px-2 py-1 rounded-full" style="background:rgba(0,0,0,.65);color:#fff">{{ __('15 s max') }}</span>
                    </div>
                    <div class="flex items-center justify-between mt-2 text-xs text-muted">
                        <span><b x-text="items.length"></b> / <span x-text="room"></span> {{ __('sélectionné') }}<span x-show="items.length>1">s</span></span>
                        <span class="flex gap-3">
                            <button type="button" x-show="sel>0" class="text-primary font-semibold" @click="cover(sel)">{{ __('Mettre en couverture') }}</button>
                            <button type="button" x-show="sel>0" class="text-primary" @click="move(sel,-1)" aria-label="{{ __('Reculer') }}">◀</button>
                            <button type="button" x-show="sel<items.length-1" class="text-primary" @click="move(sel,1)" aria-label="{{ __('Avancer') }}">▶</button>
                        </span>
                    </div>
                    <div class="flex gap-2 mt-2 overflow-x-auto pb-1" style="scrollbar-width:thin" data-media-strip>
                        <template x-for="(it,i) in items" :key="'t'+it.key">
                            <div class="relative flex-shrink-0 rounded-lg overflow-hidden" style="width:4.2rem;height:4.2rem;cursor:pointer" :style="{outline: sel===i ? '3px solid #f97316' : '1px solid var(--c-border)', outlineOffset: sel===i ? '-3px' : '-1px'}" @click="sel=i">
                                <template x-if="!it.video"><img :src="it.url" class="w-full h-full object-cover" alt=""></template>
                                <template x-if="it.video"><video :src="it.url" class="w-full h-full object-cover" muted playsinline preload="metadata"></video></template>
                                <span x-show="it.video" class="absolute bottom-0.5 left-0.5 text-white" style="filter:drop-shadow(0 0 2px #000)"><x-icon name="play" class="w-4 h-4" /></span>
                                <span class="absolute top-0.5 left-0.5 text-[10px] font-bold px-1 rounded" style="background:rgba(0,0,0,.65);color:#fff" x-text="i+1"></span>
                                <button type="button" class="absolute top-0.5 right-0.5 flex items-center justify-center rounded-full" style="width:1.2rem;height:1.2rem;background:rgba(0,0,0,.75);color:#fff;font-size:.7rem;line-height:1" @click.stop="remove(i)" aria-label="{{ __('Retirer') }}">✕</button>
                            </div>
                        </template>
                        <button type="button" x-show="items.length<room" @click="pick()" class="flex-shrink-0 flex flex-col items-center justify-center rounded-lg text-xs" style="width:4.2rem;height:4.2rem;border:2px dashed var(--c-border);color:var(--c-primary)" aria-label="{{ __('Ajouter d\'autres photos ou vidéos') }}"><x-icon name="plus" class="w-5 h-5" />{{ __('Ajouter') }}</button>
                    </div>
                    <p class="text-xs mt-1" style="color:#dc2626" x-show="note" x-text="note"></p>
                </div>
            </div>
        </div>
        <div><label class="input-label">{{ __('Titre') }}</label><input name="title" maxlength="100" required class="input w-full" value="{{ $listing?->title }}" placeholder="{{ __('Ex. : iPhone 13, 128 Go') }}"></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="input-label">{{ __('Prix (XOF)') }}</label><input name="price" type="number" min="0" required class="input w-full" value="{{ $listing ? (int) $listing->price : '' }}"></div>
            <div><label class="input-label">{{ __('Catégorie') }}</label><select name="category" required class="select w-full">@foreach($categories as $k=>$l)<option value="{{ $k }}" @selected($listing?->category === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="input-label">{{ __('État') }}</label><select name="condition" class="select w-full"><option value="">—</option>@foreach($conditions as $k=>$l)<option value="{{ $k }}" @selected($listing?->condition === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="input-label">{{ __('Lieu') }}</label><input name="location_name" maxlength="100" class="input w-full" value="{{ $listing?->location_name }}" placeholder="{{ __('Ville, quartier') }}"></div>
        </div>
        @if($groups->count())
        <div><label class="input-label">{{ __('Publier dans un groupe (optionnel)') }}</label>
            <select name="group_id" class="select w-full"><option value="">{{ __('Marketplace public') }}</option>@foreach($groups as $g)<option value="{{ $g->id }}" @selected($listing?->group_id === $g->id)>{{ $g->name }}</option>@endforeach</select></div>
        @endif
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="price_negotiable" value="1" @checked($listing?->price_negotiable)> {{ __('Prix négociable (autorise les offres)') }}</label>
        <div><label class="input-label">{{ __('Description') }}</label><textarea name="description" rows="5" maxlength="3000" class="textarea w-full">{{ $listing?->description }}</textarea></div>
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
