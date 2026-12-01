@extends('layouts.app')
@section('title','Mes recours')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">⚖️ Recours & Appels</h1>
    <div class="card mb-6" x-data="{show:false}">
        <h3 class="font-bold mb-2">Soumettre un recours</h3>
        <p class="text-sm text-muted mb-4">Si vous estimez qu'une décision de modération est injuste, vous pouvez faire appel.</p>
        <button @click="show=!show" class="btn-primary text-sm">+ Nouveau recours</button>
        <div x-show="show" x-cloak class="mt-4 space-y-3">
            <form onsubmit="event.preventDefault();fetch('/appeals',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({type:this.querySelector('[name=type]').value,reason:this.querySelector('[name=reason]').value,evidence:this.querySelector('[name=evidence]').value})}).then(r=>r.json()).then(d=>alert(d.message)||location.reload())">
                <select name="type" class="input-field mb-3"><option value="ban">Suspension / Bannissement</option><option value="content_removal">Suppression de contenu</option><option value="account_restriction">Restriction de compte</option></select>
                <textarea name="reason" class="textarea-field mb-3" rows="4" placeholder="Expliquez pourquoi vous contestez cette décision…" required></textarea>
                <textarea name="evidence" class="textarea-field mb-3" rows="3" placeholder="Preuves ou éléments supplémentaires (optionnel)"></textarea>
                <button type="submit" class="btn-primary">Soumettre le recours</button>
            </form>
        </div>
    </div>
    <div class="space-y-3">
        @forelse($appeals as $appeal)
        <div class="card">
            <div class="flex items-start justify-between">
                <div>
                    <p class="font-semibold text-sm">{{ ucfirst(str_replace('_',' ',$appeal->metadata['type'] ?? 'recours')) }}</p>
                    <p class="text-sm text-muted mt-1">{{ $appeal->metadata['reason'] ?? '' }}</p>
                    <p class="text-xs text-muted mt-1">{{ $appeal->created_at->diffForHumans() }}</p>
                </div>
                <span class="px-2 py-1 text-xs rounded-full {{ $appeal->metadata['status']==='pending'?'bg-yellow-100 text-yellow-800':'bg-green-100 text-green-800' }}">
                    {{ $appeal->metadata['status'] === 'pending' ? 'En attente' : 'Traité' }}
                </span>
            </div>
        </div>
        @empty
        <div class="card text-center py-8 text-muted">Aucun recours soumis.</div>
        @endforelse
    </div>
</div>
@endsection
