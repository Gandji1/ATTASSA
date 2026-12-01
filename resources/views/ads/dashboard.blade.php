@extends('layouts.app')
@section('title','Gestionnaire de publicités')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6" x-data="{showForm:false}">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">📣 Gestionnaire de publicités</h1>
        <button @click="showForm=!showForm" class="btn-primary">+ Nouvelle campagne</button>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="card text-center"><p class="text-2xl font-bold text-primary">{{ number_format($account->total_spent,0,',',' ') }}</p><p class="text-xs text-muted">XOF dépensés</p></div>
        <div class="card text-center"><p class="text-2xl font-bold">{{ $campaigns->total() }}</p><p class="text-xs text-muted">Campagnes</p></div>
        <div class="card text-center"><p class="text-2xl font-bold text-green-600">{{ $campaigns->where('status','active')->count() }}</p><p class="text-xs text-muted">Actives</p></div>
        <div class="card text-center"><p class="text-2xl font-bold">{{ number_format($campaigns->sum('impressions')) }}</p><p class="text-xs text-muted">Impressions</p></div>
    </div>
    <div x-show="showForm" x-cloak class="card mb-6">
        <h3 class="font-bold mb-4">Créer une campagne</h3>
        <form class="grid grid-cols-2 gap-3" onsubmit="event.preventDefault();const d={name:this.name.value,objective:this.objective.value,daily_budget:parseFloat(this.budget.value),starts_at:this.starts_at.value};fetch('/ads/campaigns',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify(d)}).then(()=>location.reload())">
            <input type="text" name="name" placeholder="Nom de la campagne" class="input-field col-span-2" required>
            <select name="objective" class="input-field"><option value="awareness">Notoriété de la marque</option><option value="reach">Portée</option><option value="traffic">Trafic vers un site</option><option value="engagement">Engagement</option><option value="conversions">Conversions</option></select>
            <input type="number" name="budget" placeholder="Budget journalier (XOF)" class="input-field" min="1000">
            <input type="date" name="starts_at" class="input-field" required>
            <div class="col-span-2 flex gap-2">
                <button type="submit" class="btn-primary flex-1">Créer</button>
                <button type="button" @click="showForm=false" class="btn-ghost">Annuler</button>
            </div>
        </form>
    </div>
    <div class="space-y-3">
        @forelse($campaigns as $campaign)
        <div class="card">
            <div class="flex items-center justify-between mb-3">
                <div><h3 class="font-bold">{{ $campaign->name }}</h3><p class="text-xs text-muted">{{ ucfirst($campaign->objective) }} · depuis {{ $campaign->starts_at->format('d M Y') }}</p></div>
                <span class="px-3 py-1 rounded-full text-xs font-bold {{ match($campaign->status){'active'=>'bg-green-100 text-green-800','paused'=>'bg-yellow-100 text-yellow-800','pending_review'=>'bg-blue-100 text-blue-800','rejected'=>'bg-red-100 text-red-800',default=>'bg-surface text-muted'} }}">{{ str_replace('_',' ',ucfirst($campaign->status)) }}</span>
            </div>
            <div class="grid grid-cols-4 gap-2 text-center text-sm">
                <div class="bg-surface rounded-lg p-2"><p class="font-bold">{{ number_format($campaign->impressions) }}</p><p class="text-xs text-muted">Impressions</p></div>
                <div class="bg-surface rounded-lg p-2"><p class="font-bold">{{ number_format($campaign->clicks) }}</p><p class="text-xs text-muted">Clics</p></div>
                <div class="bg-surface rounded-lg p-2"><p class="font-bold">{{ number_format($campaign->ctr*100,2) }}%</p><p class="text-xs text-muted">CTR</p></div>
                <div class="bg-surface rounded-lg p-2"><p class="font-bold">{{ number_format($campaign->total_spent,0,',',' ') }}</p><p class="text-xs text-muted">XOF dépensés</p></div>
            </div>
        </div>
        @empty
        <div class="card text-center py-10 text-muted">Aucune campagne. Créez votre première publicité !</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $campaigns->links() }}</div>
</div>
@endsection
