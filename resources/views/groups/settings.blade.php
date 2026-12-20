@extends('layouts.app')
@section('title', $group->name.' — Paramètres')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="settings" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Paramètres du groupe</h1>
    <div class="space-y-4">
        <div class="card card-body">
            <h3 class="font-bold mb-4">Informations générales</h3>
            <form class="space-y-3" onsubmit="event.preventDefault();act('/groups/{{ $group->slug }}','PUT',{name:this.querySelector('[name=name]').value,description:this.querySelector('[name=description]').value,rules:this.querySelector('[name=rules]').value.split('\n').map(function(l){return l.trim()}).filter(Boolean)}).then(()=>toast('Groupe enregistré','success')).catch(()=>{})">
                <div><label class="text-sm font-medium text-muted mb-1 block">Nom du groupe</label><input type="text" name="name" value="{{ $group->name }}" class="input-field"></div>
                <div><label class="text-sm font-medium text-muted mb-1 block">Description</label><textarea name="description" class="textarea-field" rows="3">{{ $group->description }}</textarea></div>
                <div><label class="text-sm font-medium text-muted mb-1 block">Règles du groupe</label>
                    <textarea name="rules" class="textarea-field" rows="4" placeholder="Listez les règles de votre groupe…">{{ is_array($group->rules) ? implode("\n",$group->rules) : $group->rules }}</textarea>
                </div>
                <button type="submit" class="btn-primary">Sauvegarder</button>
            </form>
        </div>
        <div class="card card-body">
            <h3 class="font-bold mb-4">Confidentialité</h3>
            <p class="text-sm text-muted mb-2">Type actuel : <strong>{{ ucfirst($group->privacy) }}</strong></p>
            <p class="text-xs text-muted">La modification du type de groupe peut affecter la visibilité du groupe et de ses membres. Contactez le support si vous devez changer la confidentialité.</p>
        </div>
        @if($group->user_id === auth()->id())
        <div class="card card-body">
            <h3 class="font-bold mb-4 text-red-600">Zone de danger</h3>
            <button onclick="if(confirm('Supprimer définitivement ce groupe ? Cette action est irréversible.'))act('/groups/{{ $group->slug }}','DELETE').then(()=>window.location='/groups').catch(()=>{})" class="btn-ghost text-red-600 border border-red-200"><x-icon name="trash" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Supprimer le groupe</button>
        </div>
        @endif
    </div>
</div>
@endsection
