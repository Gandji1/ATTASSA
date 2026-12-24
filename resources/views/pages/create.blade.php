@extends('layouts.app')
@section('title','Créer une page')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">{{ __('Créer une page') }}</h1>
    <form class="card card-body space-y-4" x-data="{busy:false,err:''}"
          x-on:submit.prevent="busy=true;err='';const f=$event.target;act('{{ route('pages.store') }}','POST',{name:f.name.value,category:f.category.value,description:f.description.value,website:f.website.value||null,phone:f.phone.value||null,email:f.email.value||null},{silent:true}).then(d=>window.location='/pages/'+d.slug).catch(e=>{err=e.message;busy=false})">
        <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Nom de la page *') }}</label><input type="text" name="name" class="input-field" maxlength="75" required></div>
        <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Catégorie *') }}</label>
            <select name="category" class="input-field" required><option value="">{{ __('Choisir…') }}</option><option>{{ __('Entreprise locale') }}</option><option>{{ __('Artiste / Musicien') }}</option><option>{{ __('Marque / Produit') }}</option><option>{{ __('Personnalité publique') }}</option><option>{{ __('ONG / Association') }}</option><option>{{ __('Media / Actualités') }}</option><option>{{ __('Éducation') }}</option><option>{{ __('Restaurant / Bar') }}</option><option>{{ __('Autre') }}</option></select>
        </div>
        <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Description') }}</label><textarea name="description" class="textarea-field" rows="3" maxlength="255"></textarea></div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Site web') }}</label><input type="url" name="website" class="input-field" placeholder="{{ __('https://') }}"></div>
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Téléphone') }}</label><input type="text" name="phone" class="input-field" maxlength="20"></div>
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('E-mail') }}</label><input type="email" name="email" class="input-field"></div>
        </div>
        <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
        <button type="submit" class="btn-primary w-full py-3" :disabled="busy">{{ __('Créer la page') }}</button>
    </form>
</div>
@endsection
