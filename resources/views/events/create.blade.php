@extends('layouts.app')
@section('title','Créer un événement')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">Créer un événement</h1>
    <div class="card space-y-4">
        <form class="space-y-4" onsubmit="event.preventDefault();const fd=new FormData(this);fetch('/events',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'},body:fd}).then(r=>r.json()).then(d=>d.slug?window.location='/events/'+d.slug:alert('Erreur'))">
            @csrf
            <div>
                <label class="text-sm font-medium text-muted mb-1 block">Titre de l'événement *</label>
                <input type="text" name="title" class="input-field" required placeholder="Nom de l'événement">
            </div>
            <div>
                <label class="text-sm font-medium text-muted mb-1 block">Photo de couverture</label>
                <input type="file" name="cover" accept="image/*" class="input-field">
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div><label class="text-sm font-medium text-muted mb-1 block">Date de début *</label><input type="datetime-local" name="starts_at" class="input-field" required></div>
                <div><label class="text-sm font-medium text-muted mb-1 block">Date de fin</label><input type="datetime-local" name="ends_at" class="input-field"></div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div><label class="text-sm font-medium text-muted mb-1 block">Type</label>
                    <select name="type" class="input-field"><option value="in_person">📍 En personne</option><option value="online">💻 En ligne</option></select>
                </div>
                <div><label class="text-sm font-medium text-muted mb-1 block">Confidentialité</label>
                    <select name="privacy" class="input-field"><option value="public">🌍 Public</option><option value="friends">👥 Amis</option><option value="private">🔒 Privé</option></select>
                </div>
            </div>
            <div><label class="text-sm font-medium text-muted mb-1 block">Lieu</label><input type="text" name="location_name" class="input-field" placeholder="Adresse ou ville"></div>
            <div><label class="text-sm font-medium text-muted mb-1 block">Lien en ligne</label><input type="url" name="online_link" class="input-field" placeholder="https://meet.google.com/…"></div>
            <div><label class="text-sm font-medium text-muted mb-1 block">Description</label><textarea name="description" class="textarea-field" rows="4" placeholder="Décrivez votre événement…"></textarea></div>
            <div class="grid grid-cols-2 gap-4">
                <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" name="is_paid" value="1"> Événement payant</label>
                <div><input type="number" name="ticket_price" class="input-field" placeholder="Prix du billet (XOF)" min="0"></div>
            </div>
            <button type="submit" class="btn-primary w-full py-3">Créer l'événement</button>
        </form>
    </div>
</div>
@endsection
