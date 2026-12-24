@extends('layouts.app')
@section('title', $page->name)
@section('content')
@php
    $canPublish = $userRole && $page->userCan(auth()->id(), 'publish');
    $paid = $page->hasPaidSubscription();
    $subActive = $subscription && $subscription->isActive();
@endphp
<div class="max-w-4xl mx-auto"
     x-data="{
        tab: location.hash === '#about' ? 'about' : (location.hash === '#reviews' ? 'reviews' : 'posts'),
        following: @js($isFollower), notif: @js($notificationsOn), followers: {{ (int) $page->followers_count }},
        subscribed: @js($subActive), autoRenew: @js($subActive ? (bool) $subscription->auto_renew : false), until: @js($subActive ? $subscription->expires_at->translatedFormat('d F Y') : null),
        busy: false,
        async follow(){ if(this.busy) return; this.busy=true; try{ const d = await act(this.following ? '{{ route('pages.unfollow', $page) }}' : '{{ route('pages.follow', $page) }}'); this.following = d.following; this.followers = d.followers_count; this.notif = !!d.notifications_on; }catch(e){} this.busy=false },
        async toggleNotif(){ try{ const d = await act('{{ route('pages.notifications', $page) }}','POST',{enabled: !this.notif}); this.notif = d.notifications_on; toast(this.notif ? 'Notifications activées' : 'Notifications désactivées','success') }catch(e){} },
        async subscribe(){ if(this.busy) return; if(!confirm('S\'abonner pour {{ number_format((float) $page->subscription_price, 0, ',', ' ') }} XOF / mois ? Le montant est débité de votre portefeuille.')) return; this.busy=true; try{ const d = await act('{{ route('pages.subscribe', $page) }}'); toast('Abonnement activé','success'); location.reload() }catch(e){} this.busy=false },
        async cancelSub(){ if(!confirm('Arrêter le renouvellement ? Vous gardez l\'accès jusqu\'au '+this.until+'.')) return; try{ await act('{{ route('pages.subscribe.cancel', $page) }}','DELETE'); this.autoRenew=false; toast('Renouvellement arrêté','success') }catch(e){} },
        async resumeSub(){ try{ await act('{{ route('pages.subscribe.resume', $page) }}'); this.autoRenew=true; toast('Renouvellement réactivé','success') }catch(e){} },
        setTab(t){ this.tab=t; history.replaceState(null,'', t==='posts' ? location.pathname : '#'+t) }
     }" x-on:hashchange.window="tab = location.hash === '#about' ? 'about' : (location.hash === '#reviews' ? 'reviews' : 'posts')">
    <div class="relative">
        <img src="{{ $page->cover_url }}" alt="" class="w-full h-52 object-cover rounded-b-xl bg-gray-100" data-img="cover">
        @if($canEditPage)
        <button type="button" class="absolute bottom-3 right-3 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white/90 text-sm font-semibold shadow hover:bg-white" data-edit-cover
                x-on:click="window.dispatchEvent(new CustomEvent('edit-image',{detail:{kind:'cover',url:'{{ route('pages.cover', $page) }}',removeUrl:'{{ route('pages.cover.remove', $page) }}',hasImage:@js((bool) $page->cover_photo)}}))"><x-icon name="camera" class="w-4 h-4" /> <span class="hidden sm:inline">{{ __('Modifier la couverture') }}</span></button>
        @endif
        <div class="absolute -bottom-10 left-6">
            <img src="{{ $page->avatar_url }}" alt="{{ $page->name }}" class="w-20 h-20 rounded-xl border-4 border-white shadow-lg object-cover bg-white" data-img="avatar">
            @if($canEditPage)
            <button type="button" class="absolute -bottom-1 -right-1 w-8 h-8 rounded-full bg-white shadow border flex items-center justify-center hover:bg-gray-50" style="border-color:var(--c-border)" aria-label="{{ __('Modifier la photo de profil') }}" title="{{ __('Modifier la photo de profil') }}" data-edit-avatar
                    x-on:click="window.dispatchEvent(new CustomEvent('edit-image',{detail:{kind:'avatar',url:'{{ route('pages.avatar', $page) }}',removeUrl:'{{ route('pages.avatar.remove', $page) }}',hasImage:@js((bool) $page->avatar)}}))"><x-icon name="camera" class="w-4 h-4" /></button>
            @endif
        </div>
    </div>
    @if($canEditPage)
        @include('partials.image-editor')
    @endif
    <div class="card rounded-t-none border-t-0 pt-14 pb-4 px-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold flex items-center gap-2">{{ $page->name }}@if($page->is_verified)<span class="text-accent" title="{{ __('Page vérifiée') }}">✓</span>@endif</h1>
                <p class="text-sm text-muted">
                    {{ $page->category }} · <span data-testid="followers" x-text="followers.toLocaleString('fr-FR')">{{ number_format($page->followers_count) }}</span> abonnés
                    @if($page->reviews_count > 0) · <a href="#reviews" @click.prevent="setTab('reviews')" class="hover:underline">★ {{ number_format($page->rating, 1) }} ({{ $page->reviews_count }})</a>@endif
                </p>
                @if(! $page->is_published)<p class="text-xs text-amber-600 mt-1">{{ __('Cette page n\'est pas publiée : seule son équipe la voit.') }}</p>@endif
            </div>
            <div class="flex flex-wrap gap-2 items-center">
                @if(! $userRole || auth()->id() !== $page->user_id)
                <button type="button" x-on:click="follow()" :disabled="busy" :class="following ? 'btn-ghost' : 'btn-primary'" x-text="following ? '✓ Abonné' : trad('+ Suivre')">{{ $isFollower ? '✓ Abonné' : '+ Suivre' }}</button>
                <button type="button" x-show="following" x-cloak x-on:click="toggleNotif()" class="btn-ghost" :title="notif ? 'Désactiver les notifications' : trad('Activer les notifications')" x-text="notif ? '🔔' : '🔕'"><x-icon name="bell-off" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>
                @endif
                @if($paid && ! $userRole)
                    <template x-if="!subscribed">
                        <button type="button" x-on:click="subscribe()" :disabled="busy" class="btn-accent"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> S'abonner · {{ number_format((float) $page->subscription_price, 0, ',', ' ') }} XOF/mois</button>
                    </template>
                    <template x-if="subscribed">
                        <span class="flex items-center gap-2 text-sm">
                            <span class="badge" title="{{ __('Accès ouvert jusqu\'au') }}" x-text="'Abonné jusqu\'au ' + until"></span>
                            <button type="button" x-show="autoRenew" x-on:click="cancelSub()" class="text-xs text-red-600 hover:underline">{{ __('Arrêter') }}</button>
                            <button type="button" x-show="!autoRenew" x-on:click="resumeSub()" class="text-xs text-primary hover:underline">{{ __('Réactiver') }}</button>
                        </span>
                    </template>
                @endif
                @if($page->action_button && $page->action_button_url)<a href="{{ $page->action_button_url }}" target="_blank" rel="noopener noreferrer" class="btn-accent">{{ ['call'=>'Appeler','message'=>'Message','book'=>'Réserver','reserve'=>'Réserver','sign_up'=>"S'inscrire",'buy'=>'Acheter','learn_more'=>'En savoir plus'][$page->action_button] ?? 'Ouvrir' }}</a>@endif
                @if($userRole)<a href="{{ route('pages.edit', $page) }}" class="btn-ghost"><x-icon name="settings" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Gérer') }}</a>@endif
                @if(! $userRole)<button type="button" onclick="reportContent('App\\Models\\Page',{{ $page->id }})" class="btn-ghost" title="{{ __('Signaler la page') }}"><x-icon name="flag" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </button>@endif
            </div>
        </div>
        @if($page->description)<p class="text-sm text-muted mt-2">{{ $page->description }}</p>@endif
        <div class="tab-nav mt-4">
            <button type="button" class="tab-item" :class="tab==='posts' && 'active'" x-on:click="setTab('posts')">{{ __('Publications') }}</button>
            <button type="button" class="tab-item" :class="tab==='about' && 'active'" x-on:click="setTab('about')">{{ __('À propos') }}</button>
            <button type="button" class="tab-item" :class="tab==='reviews' && 'active'" x-on:click="setTab('reviews')">Avis @if($page->reviews_count)({{ $page->reviews_count }})@endif</button>
        </div>
    </div>

    @if($canEditPage)
        @php
            $etapes = [
                [__('Ajoutez une photo de profil'), (bool) $page->avatar, 'avatar'],
                [__('Ajoutez une photo de couverture'), (bool) $page->cover_photo, 'cover'],
                [__('Décrivez votre page'), filled($page->description), route('pages.edit', $page).'#page-info'],
                ['Ajoutez un moyen de contact ou un bouton d\'action', filled($page->phone) || filled($page->email) || filled($page->website) || filled($page->action_button), route('pages.edit', $page).'#page-info'],
                [__('Indiquez vos horaires et votre adresse'), ! empty($page->hours) || filled($page->address), route('pages.edit', $page).'#page-hours'],
            ];
            $faites = collect($etapes)->where(1, true)->count();
        @endphp
        @if($faites < count($etapes))
        <div class="card card-body mt-3" data-page-setup>
            <div class="flex items-center justify-between gap-2 mb-1"><h3 class="font-bold text-sm">{{ __('Terminez la configuration de votre page') }}</h3><span class="text-xs text-muted">{{ $faites }} / {{ count($etapes) }}</span></div>
            <div class="h-1.5 rounded-full bg-gray-200 mb-3 overflow-hidden"><div class="h-full bg-primary" style="width:{{ round($faites / count($etapes) * 100) }}%"></div></div>
            <ul class="space-y-1.5 text-sm">
                @foreach($etapes as [$libelle, $fait, $cible])
                <li class="flex items-center gap-2">
                    <span class="w-5 h-5 rounded-full flex items-center justify-center text-xs {{ $fait ? 'bg-green-500 text-white' : 'border' }}">{{ $fait ? '✓' : '' }}</span>
                    @if($fait)<span class="text-muted line-through">{{ $libelle }}</span>
                    @elseif(in_array($cible, ['avatar', 'cover'], true))
                    <button type="button" class="text-primary hover:underline text-left" x-on:click="window.dispatchEvent(new CustomEvent('edit-image',{detail:{kind:'{{ $cible }}',url:'{{ $cible === 'avatar' ? route('pages.avatar', $page) : route('pages.cover', $page) }}',removeUrl:'',hasImage:false}}))">{{ $libelle }}</button>
                    @else<a href="{{ $cible }}" class="text-primary hover:underline">{{ $libelle }}</a>@endif
                </li>
                @endforeach
            </ul>
        </div>
        @endif
    @endif

    {{-- Publications --}}
    <div x-show="tab==='posts'" class="mt-4 max-w-xl mx-auto space-y-4 px-2">
        @if($canPublish)
        <form class="card card-body space-y-2" x-data="{busy:false,err:'',subOnly:false}" x-on:submit.prevent="busy=true;err='';const fd=new FormData($event.target);fd.set('postable_type','page');fd.set('postable_id','{{ $page->id }}');fd.set('subscribers_only',subOnly?1:0);fetch('{{ route('posts.store') }}',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:fd}).then(async r=>{const d=await r.json();if(r.ok)location.reload();else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}}).catch(()=>{err='Erreur réseau';busy=false})">
            <textarea name="content" rows="2" class="textarea-field" placeholder="Publier au nom de {{ $page->name }}…" required></textarea>
            <input type="file" name="attachments[]" accept="image/*,video/*" multiple class="text-xs">
            <div class="flex items-center gap-3 flex-wrap">
                <select name="privacy" class="input-field !w-auto text-sm"><option value="public">{{ __('Public') }}</option><option value="page_followers">{{ __('Abonnés de la page') }}</option></select>
                @if($paid)<label class="text-sm flex items-center gap-1"><input type="checkbox" x-model="subOnly"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Réservé aux abonnés payants') }}</label>@endif
                <button class="btn-primary text-sm px-4 ml-auto" :disabled="busy">{{ __('Publier') }}</button>
            </div>
            <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
        </form>
        @endif

<div id="live-posts" class="space-y-4">
        @foreach($posts as $post)
            <div>
                @include('components.post-card', ['post' => $post])
                @if($userRole && $page->userCan(auth()->id(), 'edit') && ! $post->is_pinned)
                <button type="button" onclick="act('{{ route('pages.posts.pin', [$page, $post]) }}').then(()=>location.reload())" class="text-xs text-primary hover:underline mt-1"><x-icon name="pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Épingler sur la page') }}</button>
                @endif
            </div>
        @endforeach
</div>
<script>document.addEventListener('DOMContentLoaded', () => window.initLiveFeed && window.initLiveFeed({ kind: 'post', list: '#live-posts', url: '/feed/fresh', scope: 'page:{{ $page->id }}', now: {{ now()->timestamp }}, poll: {{ (int) config('feed.poll_seconds', 45) }} }));</script>

        @if($lockedCount > 0)
        <div class="card text-center py-8" data-testid="locked">
            <div class="text-3xl mb-2"><x-icon name="lock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
            <p class="font-semibold">{{ $lockedCount }} publication{{ $lockedCount > 1 ? 's' : '' }} réservée{{ $lockedCount > 1 ? 's' : '' }} aux abonnés</p>
            <p class="text-sm text-muted">Abonnez-vous pour {{ number_format((float) $page->subscription_price, 0, ',', ' ') }} XOF / mois pour y accéder.</p>
        </div>
        @endif
        @if($posts->isEmpty() && $lockedCount === 0)
        <div class="card text-center py-10 text-muted">{{ __('Aucune publication.') }}</div>
        @endif
        {{ $posts->links() }}
    </div>

    {{-- À propos --}}
    <div x-show="tab==='about'" x-cloak class="mt-4 max-w-xl mx-auto px-2">
        <div class="card card-body space-y-2 text-sm">
            @if($page->description)<p>{{ $page->description }}</p>@endif
            <p><span class="text-muted">{{ __('Catégorie :') }}</span> {{ $page->category }}</p>
            @if($page->address)<p><x-icon name="map-pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $page->address }}</p>@endif
            @if($page->website)<p><x-icon name="globe" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <a href="{{ $page->website }}" target="_blank" rel="noopener noreferrer nofollow" class="text-primary hover:underline">{{ $page->website }}</a></p>@endif
            @if($page->phone)<p><x-icon name="phone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <a href="tel:{{ $page->phone }}" class="hover:underline">{{ $page->phone }}</a></p>@endif
            @if($page->email)<p><x-icon name="mail" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <a href="mailto:{{ $page->email }}" class="hover:underline">{{ $page->email }}</a></p>@endif
            @if($page->price_range)<p><x-icon name="wallet" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $page->price_range }}</p>@endif
            @if(! empty($page->hours))
            <div data-page-hours>
                <p class="flex items-center gap-1 font-semibold"><x-icon name="clock" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Horaires') }}</p>
                <ul class="mt-1 space-y-0.5 text-muted">
                    @foreach(\App\Models\Page::DAYS as $k => $jour)
                    <li class="flex justify-between gap-4"><span>{{ $jour }}</span><span>@if(! isset($page->hours[$k]))—@elseif(! empty($page->hours[$k]['closed']))Fermé@else{{ $page->hours[$k]['open'] }} – {{ $page->hours[$k]['close'] }}@endif</span></li>
                    @endforeach
                </ul>
            </div>
            @endif
            <p class="text-muted text-xs">Créée {{ $page->created_at->diffForHumans() }} · propriétaire : <a href="/{{ $page->owner->username }}" class="hover:underline">{{ $page->owner->full_name }}</a></p>
        </div>
    </div>

    {{-- Avis --}}
    <div x-show="tab==='reviews'" x-cloak class="mt-4 max-w-xl mx-auto px-2 space-y-3">
        @if(! $userRole)
        <div class="card card-body" x-data="{rating:{{ (int) ($myReview->rating ?? 0) }},comment:@js($myReview->comment ?? ''),busy:false,err:''}">
            <h3 class="font-bold mb-2">{{ $myReview ? 'Modifier votre avis' : 'Donnez votre avis' }}</h3>
            <div class="flex gap-1 mb-2">
                @for($i=1;$i<=5;$i++)<button type="button" x-on:click="rating={{ $i }}" :class="rating>={{ $i }}?'text-yellow-400':'text-gray-300'" class="text-3xl" aria-label="{{ $i }} étoile(s)">★</button>@endfor
            </div>
            <textarea x-model="comment" class="textarea-field mb-2" rows="2" maxlength="1000" placeholder="{{ __('Partagez votre expérience…') }}"></textarea>
            <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
            <button type="button" class="btn-primary" :disabled="busy" x-on:click="if(!rating){err='Choisissez une note.';return} busy=true;err='';act('{{ route('pages.reviews.store', $page) }}','POST',{rating,comment},{silent:true}).then(()=>location.reload()).catch(e=>{err=e.message||'Erreur';busy=false})">{{ $myReview ? 'Mettre à jour' : 'Publier l\'avis' }}</button>
            @if($myReview)<button type="button" class="text-xs text-red-600 hover:underline ml-3" onclick="act('{{ route('pages.reviews.destroy', $myReview) }}','DELETE').then(()=>location.reload())">{{ __('Supprimer mon avis') }}</button>@endif
        </div>
        @endif
        @forelse($reviews as $review)
        <div class="card card-body">
            <div class="flex items-center gap-2 mb-1">
                <img src="{{ $review->user->avatar_url }}" class="avatar avatar-sm" alt="">
                <a href="/{{ $review->user->username }}" class="font-semibold text-sm hover:underline">{{ $review->user->full_name }}</a>
                <span class="text-yellow-400 text-sm">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</span>
                <span class="text-xs text-muted ml-auto">{{ $review->created_at->diffForHumans() }}</span>
                @if($userRole && auth()->user()->can('moderate', $page))<button type="button" class="text-xs text-red-600" onclick="act('{{ route('pages.reviews.destroy', $review) }}','DELETE').then(()=>location.reload())">{{ __('Supprimer') }}</button>@endif
            </div>
            @if($review->comment)<p class="text-sm">{{ $review->comment }}</p>@endif
        </div>
        @empty
        <div class="card text-center py-8 text-muted">{{ __('Aucun avis pour le moment.') }}</div>
        @endforelse
        @if($page->reviews_count > $reviews->count())<a href="{{ route('pages.reviews', $page) }}" class="block text-center text-sm text-primary hover:underline">{{ __('Voir tous les avis') }}</a>@endif
    </div>
</div>
@endsection
