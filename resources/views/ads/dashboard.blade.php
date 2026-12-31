@extends('layouts.app')
@section('title','Gestionnaire de publicités')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6" x-data="{showForm:false}">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Gestionnaire de publicités') }}</h1>
        <a href="{{ route('ads.boosts') }}" class="btn-ghost text-sm"><x-icon name="rocket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Mes boosts') }}</a>
        <a href="{{ route('ads.pixels') }}" class="btn-ghost text-sm"><x-icon name="target" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Pixels') }}</a>
        <a href="{{ route('ads.billing') }}" class="btn-ghost text-sm"><x-icon name="receipt" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Facturation') }}</a>
        <button @click="showForm=!showForm" class="btn-primary">{{ __('+ Nouvelle campagne') }}</button>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="card card-body text-center"><p class="text-2xl font-bold text-primary">{{ number_format($account->total_spent,0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF dépensés') }}</p></div>
        <div class="card card-body text-center"><p class="text-2xl font-bold">{{ $campaigns->total() }}</p><p class="text-xs text-muted">{{ __('Campagnes') }}</p></div>
        <div class="card card-body text-center"><p class="text-2xl font-bold text-green-600">{{ $campaigns->where('status','active')->count() }}</p><p class="text-xs text-muted">{{ __('Actives') }}</p></div>
        <div class="card card-body text-center"><p class="text-2xl font-bold">{{ number_format($campaigns->sum('impressions')) }}</p><p class="text-xs text-muted">{{ __('Impressions') }}</p></div>
    </div>
    <div x-show="showForm" x-cloak class="card card-body mb-6" x-data="{err:'',busy:false}">
        <h3 class="font-bold mb-1">{{ __('Créer une campagne') }}</h3>
        <p class="text-sm text-muted mb-4">Le budget total est retenu sur votre portefeuille (argent : {{ number_format($wallet->partArgent(),0,',',' ') }} XOF · 🎁 dotation : {{ number_format($wallet->partDotation(),0,',',' ') }} XOF) et le reste non dépensé vous est remboursé à la fin. <a href="{{ route('ads.billing') }}" class="underline">{{ __('Centre de facturation') }}</a></p>
        <form class="grid grid-cols-2 gap-3" enctype="multipart/form-data"
              @submit.prevent="busy=true;err='';fetch('{{ route('ads.campaigns.store') }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:new FormData($event.target)}).then(async r=>{const d=await r.json();if(r.ok){location.reload()}else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}}).catch(()=>{err=trad('Réseau indisponible');busy=false})">
            <input type="text" name="name" placeholder="{{ __('Nom de la campagne') }}" class="input-field col-span-2" required>
            <select name="objective" class="input-field col-span-2">
                <option value="awareness">{{ __('Notoriété (facturé au CPM :') }} {{ number_format(config('monetization.ads.cpm'),0,',',' ') }} {{ __('XOF / 1000 affichages)') }}</option>
                <option value="reach">{{ __('Portée (CPM)') }}</option>
                <option value="video_views">{{ __('Vues vidéo (CPM)') }}</option>
                <option value="traffic">{{ __('Trafic vers un site (CPC :') }} {{ number_format(config('monetization.ads.cpc'),0,',',' ') }} {{ __('XOF / clic)') }}</option>
                <option value="engagement">{{ __('Engagement (CPC)') }}</option>
                <option value="leads">{{ __('Prospects (CPC)') }}</option>
                <option value="conversions">{{ __('Conversions (CPC)') }}</option>
            </select>
            <input type="number" name="total_budget" placeholder="{{ __('Budget total (XOF)') }}" class="input-field" min="{{ config('monetization.ads.min_budget') }}" required>
            <input type="number" name="daily_budget" placeholder="{{ __('Plafond journalier (optionnel)') }}" class="input-field" min="500">
            <label class="text-xs text-muted">{{ __('Début') }}<input type="date" name="starts_at" class="input-field" min="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required></label>
            <label class="text-xs text-muted">{{ __('Fin (optionnelle)') }}<input type="date" name="ends_at" class="input-field"></label>
            <input type="text" name="headline" placeholder="{{ __('Titre de l\'annonce (40 car.)') }}" maxlength="40" class="input-field col-span-2" required>
            <textarea name="body" placeholder="{{ __('Texte (125 car.)') }}" maxlength="125" class="input-field col-span-2" rows="2"></textarea>
            <input type="url" name="destination_url" placeholder="{{ __('Adresse de destination https://…') }}" class="input-field">
            <input type="text" name="cta_button" placeholder="{{ __('Bouton (ex. Acheter)') }}" maxlength="40" class="input-field">
            <label class="text-xs text-muted col-span-2">{{ __('Image ou vidéo (jpg, png, webp, mp4 — 50 Mo max). Une vidéo est aussi diffusée avant les vidéos populaires et entre les reels') }}<input type="file" name="media[]" accept="image/*,video/mp4,video/webm" class="input-field"></label>
            <select name="audience[gender]" class="input-field"><option value="all">{{ __('Tous les genres') }}</option><option value="male">{{ __('Hommes') }}</option><option value="female">{{ __('Femmes') }}</option></select>
            <input type="text" name="audience[cities][]" placeholder="{{ __('Ville ciblée (optionnel)') }}" class="input-field">
            <input type="number" name="audience[age_min]" placeholder="{{ __('Âge min.') }}" class="input-field" min="13" max="100">
            <input type="number" name="audience[age_max]" placeholder="{{ __('Âge max.') }}" class="input-field" min="13" max="100">
            <p class="col-span-2 text-sm text-red-600" x-show="err" x-text="err"></p>
            <div class="col-span-2 flex gap-2">
                <button type="submit" class="btn-primary flex-1" :disabled="busy">{{ __('Créer et soumettre à validation') }}</button>
                <button type="button" @click="showForm=false" class="btn-ghost">{{ __('Annuler') }}</button>
            </div>
        </form>
    </div>
    <div class="space-y-3">
        @forelse($campaigns as $campaign)
        <div class="card card-body">
            <div class="flex items-center justify-between mb-3">
                <div><h3 class="font-bold">{{ $campaign->name }}</h3><p class="text-xs text-muted">{{ ucfirst($campaign->objective) }} · depuis {{ $campaign->starts_at->format('d M Y') }}</p></div>
                <div class="flex items-center gap-2">
                    <span class="px-3 py-1 rounded-full text-xs font-bold {{ match($campaign->status){'active'=>'bg-green-100 text-green-800','paused'=>'bg-yellow-100 text-yellow-800','pending_review'=>'bg-blue-100 text-blue-800','rejected'=>'bg-red-100 text-red-800',default=>'bg-surface text-muted'} }}">{{ ['active'=>'Active','paused'=>'En pause','pending_review'=>'En validation','rejected'=>'Rejetée','completed'=>'Terminée','cancelled'=>'Annulée'][$campaign->status] ?? $campaign->status }}</span>
                    @foreach(['active'=>[['pause','Pause']],'paused'=>[['resume','Reprendre']]][$campaign->status] ?? [] as [$act,$lib])
                        <button class="text-xs btn-ghost" onclick="act('{{ route('ads.campaigns.action',$campaign) }}','POST',{action:'{{ $act }}'}).then(()=>location.reload()).catch(()=>{})">{{ $lib }}</button>
                    @endforeach
                    @if(in_array($campaign->status,['active','paused','pending_review']))
                        <button class="text-xs btn-ghost" style="color:#dc2626" onclick="if(confirm('Annuler la campagne ? Le budget non dépensé sera remboursé.'))act('{{ route('ads.campaigns.action',$campaign) }}','POST',{action:'cancel'}).then(()=>location.reload()).catch(()=>{})">{{ __('Annuler') }}</button>
                    @endif
                </div>
            </div>
            <div class="grid grid-cols-4 gap-2 text-center text-sm">
                <div class="bg-surface rounded-lg p-2"><p class="font-bold">{{ number_format($campaign->impressions) }}</p><p class="text-xs text-muted">{{ __('Impressions') }}</p></div>
                <div class="bg-surface rounded-lg p-2"><p class="font-bold">{{ number_format($campaign->clicks) }}</p><p class="text-xs text-muted">{{ __('Clics') }}</p></div>
                <div class="bg-surface rounded-lg p-2"><p class="font-bold">{{ number_format($campaign->ctr*100,2) }} %</p><p class="text-xs text-muted">{{ __('CTR') }}</p></div>
                <div class="bg-surface rounded-lg p-2"><p class="font-bold">{{ number_format($campaign->total_spent,0,',',' ') }} / {{ number_format($campaign->budget_held,0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF dépensés / budget') }}</p></div>
            </div>
        </div>
        @empty
        <div class="card text-center py-10 text-muted">{{ __('Aucune campagne. Créez votre première publicité !') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $campaigns->links() }}</div>
</div>
@endsection
