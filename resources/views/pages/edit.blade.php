@extends('layouts.app')
@section('title', 'Gérer — '.$page->name)
@section('content')
@php $roles = ['admin'=>__('Administrateur'),'editor'=>__('Éditeur'),'moderator'=>__('Modérateur'),'advertiser'=>__('Annonceur'),'analyst'=>__('Analyste')]; @endphp
<div class="max-w-3xl mx-auto px-4 py-6 space-y-5">
    <div class="flex items-center gap-3">
        <img src="{{ $page->avatar_url }}" class="w-14 h-14 rounded-xl object-cover" alt="">
        <div class="flex-1">
            <h1 class="text-xl font-bold">{{ $page->name }}</h1>
            <p class="text-sm text-muted">Votre rôle : {{ $userRole === 'admin' && $page->user_id === auth()->id() ? 'Propriétaire' : ($roles[$userRole] ?? $userRole) }}</p>
        </div>
        <a href="{{ route('pages.show', $page) }}" class="btn-ghost">{{ __('← Voir la page') }}</a>
    </div>

    {{-- Statistiques --}}
    <div class="card card-body" x-data="{s:null}" x-init="act('{{ route('pages.stats', $page) }}','GET',null,{silent:true}).then(d=>s=d).catch(()=>{})">
        <h2 class="font-bold mb-3">{{ __('Statistiques') }}</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-center" x-show="s" x-cloak>
            <div><div class="text-xl font-bold" x-text="s?.followers">0</div><div class="text-xs text-muted">{{ __('Abonnés') }}</div></div>
            <div><div class="text-xl font-bold" x-text="s?.posts">0</div><div class="text-xs text-muted">{{ __('Publications') }}</div></div>
            <div><div class="text-xl font-bold" x-text="s?.engagement">0</div><div class="text-xs text-muted">{{ __('Interactions') }}</div></div>
            <div><div class="text-xl font-bold" x-text="s?.rating ? s.rating.toFixed(1)+' ★' : '—'">—</div><div class="text-xs text-muted" x-text="(s?.reviews||0)+' avis'"></div></div>
            <div><div class="text-xl font-bold" x-text="s?.new_followers_30d">0</div><div class="text-xs text-muted">{{ __('Nouveaux (30 j)') }}</div></div>
            <div><div class="text-xl font-bold" x-text="s?.reach">0</div><div class="text-xs text-muted">{{ __('Vues') }}</div></div>
            <div><div class="text-xl font-bold" x-text="s?.subscribers">0</div><div class="text-xs text-muted">{{ __('Abonnés payants') }}</div></div>
        </div>
    </div>

    @if($canEdit)
    {{-- Informations --}}
    <form class="card card-body space-y-3" id="page-info" x-data="{busy:false,err:'',ok:false}"
          x-on:submit.prevent="busy=true;err='';ok=false;const f=$event.target;const b={name:f.name.value,category:f.category.value,description:f.description.value||null,website:f.website.value||null,phone:f.phone.value||null,email:f.email.value||null,address:f.address.value||null,price_range:f.price_range.value||null,action_button:f.action_button.value||null,action_button_url:f.action_button_url.value||null};@if($canTeam) b.is_published=f.is_published.checked; @endif act('{{ route('pages.update', $page) }}','PUT',b,{silent:true}).then(()=>{ok=true;toast('Page mise à jour','success')}).catch(e=>err=e.message).finally(()=>busy=false)">
        <h2 class="font-bold">{{ __('Informations') }}</h2>
        <div class="grid md:grid-cols-2 gap-3">
            <div><label class="text-sm text-muted block mb-1">{{ __('Nom') }}</label><input name="name" class="input-field" value="{{ $page->name }}" maxlength="75" required></div>
            <div><label class="text-sm text-muted block mb-1">{{ __('Catégorie') }}</label><input name="category" class="input-field" value="{{ $page->category }}" maxlength="80" required></div>
        </div>
        <div><label class="text-sm text-muted block mb-1">{{ __('Description') }}</label><textarea name="description" class="textarea-field" rows="3" maxlength="255">{{ $page->description }}</textarea></div>
        <div class="grid md:grid-cols-3 gap-3">
            <div><label class="text-sm text-muted block mb-1">{{ __('Site web') }}</label><input name="website" type="url" class="input-field" value="{{ $page->website }}"></div>
            <div><label class="text-sm text-muted block mb-1">{{ __('Téléphone') }}</label><input name="phone" class="input-field" value="{{ $page->phone }}" maxlength="20"></div>
            <div><label class="text-sm text-muted block mb-1">{{ __('E-mail') }}</label><input name="email" type="email" class="input-field" value="{{ $page->email }}"></div>
        </div>
        <div class="grid md:grid-cols-2 gap-3">
            <div><label class="text-sm text-muted block mb-1">{{ __('Adresse') }}</label><input name="address" class="input-field" value="{{ $page->address }}" maxlength="300"></div>
            <div><label class="text-sm text-muted block mb-1">{{ __('Gamme de prix') }}</label><input name="price_range" class="input-field" value="{{ $page->price_range }}" maxlength="10" placeholder="$$"></div>
        </div>
        <div class="grid md:grid-cols-2 gap-3">
            <div><label class="text-sm text-muted block mb-1">{{ __('Bouton d\'action') }}</label>
                <select name="action_button" class="input-field"><option value="">{{ __('Aucun') }}</option>@foreach(['call'=>'Appeler','message'=>'Message','book'=>'Réserver','reserve'=>'Réserver une table','sign_up'=>"S'inscrire",'buy'=>'Acheter','learn_more'=>'En savoir plus'] as $k=>$l)<option value="{{ $k }}" @selected($page->action_button === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="text-sm text-muted block mb-1">{{ __('Lien du bouton') }}</label><input name="action_button_url" type="url" class="input-field" value="{{ $page->action_button_url }}"></div>
        </div>
        @if($canTeam)<label class="text-sm flex items-center gap-2"><input type="checkbox" name="is_published" @checked($page->is_published)> {{ __('Page publiée (visible par tous)') }}</label>@endif
        <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
        <button class="btn-primary" :disabled="busy">{{ __('Enregistrer') }}</button>
    </form>

    {{-- Images --}}
    <div class="card card-body space-y-3" data-page-images>
        <h2 class="font-bold">{{ __('Photo de profil et couverture') }}</h2>
        <div class="relative rounded-xl overflow-hidden bg-gray-100">
            <img src="{{ $page->cover_url }}" alt="" class="w-full object-cover" style="aspect-ratio:820/312" data-img="cover">
            <button type="button" class="absolute bottom-2 right-2 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white/90 text-sm font-semibold shadow" data-edit-cover
                    x-data x-on:click="window.dispatchEvent(new CustomEvent('edit-image',{detail:{kind:'cover',url:'{{ route('pages.cover', $page) }}',removeUrl:'{{ route('pages.cover.remove', $page) }}',hasImage:@js((bool) $page->cover_photo)}}))"><x-icon name="camera" class="w-4 h-4" /> {{ __('Modifier la couverture') }}</button>
            <div class="absolute left-4 -bottom-0 translate-y-1/2">
                <img src="{{ $page->avatar_url }}" alt="" class="w-20 h-20 rounded-xl border-4 border-white shadow object-cover bg-white" data-img="avatar">
            </div>
        </div>
        <div class="pt-8">
            <button type="button" class="btn-ghost inline-flex items-center gap-1.5" data-edit-avatar x-data
                    x-on:click="window.dispatchEvent(new CustomEvent('edit-image',{detail:{kind:'avatar',url:'{{ route('pages.avatar', $page) }}',removeUrl:'{{ route('pages.avatar.remove', $page) }}',hasImage:@js((bool) $page->avatar)}}))"><x-icon name="camera" class="w-4 h-4" /> {{ __('Modifier la photo de profil') }}</button>
        </div>
    </div>
    @include('partials.image-editor')

    {{-- Horaires d'ouverture --}}
    <form class="card card-body space-y-3" id="page-hours" x-data="{busy:false,err:'',
            h:@js(collect(\App\Models\Page::DAYS)->map(fn ($l, $k) => ['open' => $page->hours[$k]['open'] ?? '08:00', 'close' => $page->hours[$k]['close'] ?? '18:00', 'set' => isset($page->hours[$k]), 'closed' => ! empty($page->hours[$k]['closed'])])->all()),
            save(){ this.busy=true; this.err=''; const out={}; for(const k in this.h){ const d=this.h[k]; if(!d.set) continue; out[k]=d.closed?{closed:true}:{open:d.open,close:d.close} } act('{{ route('pages.update', $page) }}','PUT',{hours:Object.keys(out).length?out:[]},{silent:true}).then(()=>toast('Horaires enregistrés','success')).catch(e=>this.err=e.message||'Erreur').finally(()=>this.busy=false) }}"
          x-on:submit.prevent="save()">
        <h2 class="font-bold">{{ __('Horaires d\'ouverture') }}</h2>
        <div class="space-y-2">
            @foreach(\App\Models\Page::DAYS as $k => $jour)
            <div class="flex items-center gap-2 text-sm flex-wrap" data-hours-row="{{ $k }}">
                <label class="w-24 flex items-center gap-2"><input type="checkbox" x-model="h.{{ $k }}.set"> {{ $jour }}</label>
                <template x-if="h.{{ $k }}.set">
                    <span class="flex items-center gap-2">
                        <label class="flex items-center gap-1"><input type="checkbox" x-model="h.{{ $k }}.closed"> {{ __('Fermé') }}</label>
                        <span x-show="!h.{{ $k }}.closed" class="flex items-center gap-1"><input type="time" class="input-field !w-auto !py-1" x-model="h.{{ $k }}.open"> à <input type="time" class="input-field !w-auto !py-1" x-model="h.{{ $k }}.close"></span>
                    </span>
                </template>
            </div>
            @endforeach
        </div>
        <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
        <button class="btn-primary" :disabled="busy">{{ __('Enregistrer les horaires') }}</button>
    </form>
    @endif

    @if($canTeam)
    {{-- Abonnement payant --}}
    <div class="card card-body space-y-3" x-data="{price:{{ (int) $page->subscription_price }},busy:false}">
        <h2 class="font-bold">{{ __('Abonnement payant') }}</h2>
        <p class="text-sm text-muted">{{ __('Les abonnés paient chaque mois et accèdent aux publications « réservées aux abonnés ». Vous recevez') }} {{ (int) round(config('monetization.page_subscription_share') * 100) }} {{ __('% du montant sur votre portefeuille ; le reste est la commission de la plateforme. Prix minimum :') }} {{ number_format(config('monetization.page_subscription_min'), 0, ',', ' ') }} {{ __('XOF. Laissez 0 pour désactiver.') }}</p>
        <div class="flex items-center gap-2">
            <input type="number" min="0" step="100" x-model.number="price" class="input-field !w-40"> <span class="text-sm">{{ __('XOF / mois') }}</span>
            <button type="button" class="btn-primary" :disabled="busy" x-on:click="busy=true;act('{{ route('pages.update', $page) }}','PUT',{subscription_price:price||0}).then(()=>toast('Prix mis à jour','success')).catch(()=>{}).finally(()=>busy=false)">{{ __('Enregistrer') }}</button>
        </div>
        @if($revenue !== null)<p class="text-sm">{{ __('Revenus nets cumulés :') }} <strong>{{ number_format($revenue, 0, ',', ' ') }} XOF</strong> · {{ $subscribers->count() }} abonné(s) actif(s)</p>@endif
        @if($subscribers->isNotEmpty())
        <ul class="text-sm divide-y">
            @foreach($subscribers as $sub)
            <li class="py-2 flex items-center gap-2"><img src="{{ $sub->user->avatar_url }}" class="avatar avatar-sm" alt=""><a href="/{{ $sub->user->username }}" class="font-medium hover:underline">{{ $sub->user->full_name }}</a><span class="text-xs text-muted ml-auto">jusqu'au {{ $sub->expires_at->translatedFormat('d M Y') }}{{ $sub->auto_renew ? '' : ' · ne se renouvelle pas' }}</span></li>
            @endforeach
        </ul>
        @endif
    </div>

    {{-- Équipe --}}
    <div class="card card-body space-y-3" x-data="{q:'',res:[],role:'editor',err:'',
            async search(){ if(this.q.trim().length<2){this.res=[];return} try{ const d=await act('/search/suggest?q='+encodeURIComponent(this.q),'GET',null,{silent:true}); this.res=d.users||[] }catch(e){} },
            async add(u){ try{ await act('{{ route('pages.admins', $page) }}','POST',{user_id:u.id,role:this.role},{silent:true}); location.reload() }catch(e){ this.err=e.message } }}">
        <h2 class="font-bold">{{ __('Équipe') }}</h2>
        <ul class="text-sm divide-y">
            <li class="py-2 flex items-center gap-2"><img src="{{ $page->owner->avatar_url }}" class="avatar avatar-sm" alt=""><span class="font-medium">{{ $page->owner->full_name }}</span><span class="badge ml-auto">{{ __('Propriétaire') }}</span></li>
            @foreach($page->admins->where('user_id', '!=', $page->user_id) as $a)
            <li class="py-2 flex items-center gap-2">
                <img src="{{ $a->user->avatar_url }}" class="avatar avatar-sm" alt=""><span class="font-medium">{{ $a->user->full_name }}</span>
                <span class="badge ml-auto">{{ $roles[$a->role] ?? $a->role }}</span>
                <button type="button" class="text-xs text-red-600 hover:underline" onclick="if(confirm('Retirer ce membre de l\'équipe ?'))act('{{ route('pages.admins.remove', [$page, $a->user_id]) }}','DELETE').then(()=>location.reload())">{{ __('Retirer') }}</button>
            </li>
            @endforeach
        </ul>
        <div class="space-y-2">
            <div class="flex gap-2">
                <input type="text" x-model="q" x-on:input.debounce.300ms="search()" class="input-field" placeholder="{{ __('Rechercher une personne à ajouter…') }}">
                <select x-model="role" class="input-field !w-auto">@foreach($roles as $k=>$l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            </div>
            <ul class="text-sm"><template x-for="u in res" :key="u.id"><li class="py-1 flex items-center gap-2"><img :src="u.avatar_url" class="avatar avatar-sm" alt=""><span x-text="u.first_name+' '+u.last_name"></span><button type="button" class="btn-ghost text-xs ml-auto" x-on:click="add(u)">{{ __('Ajouter') }}</button></li></template></ul>
            <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
        </div>
    </div>
    @endif

    @can('delete', $page)
    <div class="card card-body border border-red-200">
        <h2 class="font-bold text-red-600 mb-1">{{ __('Zone sensible') }}</h2>
        <p class="text-sm text-muted mb-3">{{ __('Supprimer la page met fin aux abonnements payants (aucun nouveau prélèvement).') }}</p>
        <button type="button" class="btn-ghost text-red-600" onclick="if(confirm('Supprimer définitivement cette page ?'))act('{{ route('pages.destroy', $page) }}','DELETE').then(()=>location.href='{{ route('pages.index') }}')"><x-icon name="trash" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Supprimer la page') }}</button>
    </div>
    @endcan
</div>
@endsection
