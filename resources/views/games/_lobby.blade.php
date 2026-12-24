{{-- Salon d'échecs : défier un ami, défis reçus, historique réel --}}
<div x-data="{ busy:false, err:'', user:'', minutes:10, inc:0 }">
    @if($received->isNotEmpty())
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-3"><x-icon name="gamepad" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Défis reçus') }}</h3>
        @foreach($received as $c)
        <div class="flex items-center gap-3 py-2 border-b last:border-0" style="border-color:var(--c-border)">
            <img src="{{ $c->challenger->avatar_url }}" class="avatar avatar-sm">
            <div class="flex-1"><p class="text-sm font-semibold">{{ $c->challenger->full_name }}</p><p class="text-xs text-muted">{{ $c->label() }} · expire {{ $c->expires_at->diffForHumans() }}</p></div>
            <a href="{{ route('games.challenges.show', $c) }}" class="btn-primary text-xs px-3 py-1.5">{{ __('Voir') }}</a>
        </div>
        @endforeach
    </div>
    @endif

    <div class="card card-body mb-6">
        <h3 class="font-bold mb-1">{{ __('Défier un ami aux échecs') }}</h3>
        <p class="text-xs text-muted mb-3">{{ __('La partie se joue sur Lichess, sans compte. Vous jouez les blancs ; votre ami reçoit une notification.') }}</p>
        @if($friends->isEmpty())
            <p class="text-sm text-muted">{{ __('Ajoutez d\'abord des amis pour pouvoir les défier.') }} <a href="{{ route('friends.index') }}" class="underline">{{ __('Trouver des amis') }}</a></p>
        @else
        <form class="grid grid-cols-2 gap-3"
              @submit.prevent="busy=true;err='';fetch('{{ route('games.challenge') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({game_id:'chess',user_id:parseInt(user),time_minutes:parseInt(minutes),increment_seconds:parseInt(inc)})}).then(async r=>{const d=await r.json();if(r.ok&&d.url){window.open(d.url,'_blank','noopener');location.reload()}else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}}).catch(()=>{err=trad('Réseau indisponible');busy=false})">
            <select x-model="user" class="input-field col-span-2" required>
                <option value="">{{ __('Choisir un ami…') }}</option>
                @foreach($friends as $f)<option value="{{ $f->id }}">{{ $f->first_name }} {{ $f->last_name }} (&#64;{{ $f->username }})</option>@endforeach
            </select>
            <select x-model="minutes" class="input-field">@foreach($timeControls as $t)<option value="{{ $t }}">{{ $t }} {{ __('min par joueur') }}</option>@endforeach</select>
            <select x-model="inc" class="input-field"><option value="0">{{ __('Sans incrément') }}</option><option value="2">{{ __('+2 s par coup') }}</option><option value="5">{{ __('+5 s par coup') }}</option><option value="10">{{ __('+10 s par coup') }}</option></select>
            <p class="col-span-2 text-sm text-red-600" x-show="err" x-text="err"></p>
            <button class="btn-primary col-span-2 py-2.5" :disabled="busy||!user" x-text="busy?'Création de la partie…':'Lancer le défi'"></button>
        </form>
        @endif
    </div>

    <div class="card card-body">
        <h3 class="font-bold mb-3">{{ __('Historique de vos défis') }}</h3>
        @forelse($history as $c)
        @php $moi = $c->challenger_id === auth()->id(); $autre = $moi ? $c->opponent : $c->challenger; $st = $c->effectiveStatus(); @endphp
        <a href="{{ route('games.challenges.show', $c) }}" class="flex items-center gap-3 py-2 border-b last:border-0 hover:bg-hover rounded" style="border-color:var(--c-border)">
            <img src="{{ $autre->avatar_url }}" class="avatar avatar-sm">
            <div class="flex-1"><p class="text-sm font-semibold">{{ $moi ? 'Vous → ' : '' }}{{ $autre->full_name }}{{ $moi ? '' : ' → vous' }}</p><p class="text-xs text-muted">{{ $c->label() }} · {{ $c->created_at->diffForHumans() }}</p></div>
            <span class="text-xs px-2 py-0.5 rounded-full {{ ['pending'=>'bg-yellow-100 text-yellow-800','accepted'=>'bg-green-100 text-green-800','declined'=>'bg-red-100 text-red-800','expired'=>'bg-surface text-muted'][$st] }}">{{ ['pending'=>'En attente','accepted'=>'Acceptée','declined'=>'Déclinée','expired'=>'Expirée'][$st] }}</span>
        </a>
        @empty
        <p class="text-sm text-muted text-center py-6">{{ __('Aucun défi pour l\'instant.') }}</p>
        @endforelse
    </div>
</div>
