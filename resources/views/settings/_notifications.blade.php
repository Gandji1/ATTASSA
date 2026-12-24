@php
    $pushOk = \App\Services\PushService::configured();
    $emailDefaults = \App\Support\NotificationChannels::EMAIL_DEFAULT_ON;
    $pushOff = \App\Support\NotificationChannels::PUSH_DEFAULT_OFF;
@endphp
<div class="card card-body" x-data='notifPrefs(@json((object) (auth()->user()->notification_preferences ?? [])), @json($emailDefaults), @json($pushOff), @json($pushOk ? config("webpush.public_key") : null))' data-notif-prefs>
    <div class="p-3 rounded-xl bg-surface mb-5 text-sm" data-push-device x-show="vapid" x-cloak>
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <div>
                <p class="font-semibold"><x-icon name="bell" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Notifications sur cet appareil') }}</p>
                <p class="text-xs text-muted" x-text="deviceMsg"></p>
            </div>
            <button type="button" class="btn btn-ghost text-xs" x-show="supported" x-on:click="toggleDevice()" :disabled="busy" x-text="subscribed ? 'Désactiver' : trad('Activer')" data-push-toggle></button>
        </div>
    </div>
    <p class="text-xs text-muted mb-4">{{ __('Le bouton de gauche active la catégorie dans l\'application (la cloche).') }} <strong>{{ __('E-mail') }}</strong> {{ __(': au plus un e-mail toutes les') }} {{ \App\Listeners\DeliverNotificationChannels::EMAIL_WINDOW_MINUTES }} {{ __('minutes par catégorie, avec un lien pour se désinscrire.') }} <strong>{{ __('Push') }}</strong> {{ __(': notification sur vos appareils activés ci-dessus.') }}</p>
        <form @submit.prevent="saving=true;fetch('/settings/notifications',{method:'PUT',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({notifications:prefs})}).then(r=>{saving=false;window.toast(r.ok?'Préférences sauvegardées':'Échec de la sauvegarde',r.ok?'success':'error')})">
        @foreach([
            'general' => [
                ['key'=>'likes',           'label'=>'Réactions sur vos publications',        'icon'=>'❤️'],
                ['key'=>'comments',        'label'=>'Commentaires sur vos publications',      'icon'=>'💬'],
                ['key'=>'shares',          'label'=>'Partages de vos publications',           'icon'=>'🔁'],
                ['key'=>'tags',            'label'=>'Mentions et tags',                       'icon'=>'@️'],
                ['key'=>'messages',        'label'=>'Nouveaux messages (quand vous n\'êtes pas connecté)', 'icon'=>'✉️'],
                ['key'=>'calls',           'label'=>'Appels manqués',                         'icon'=>'📞'],
                ['key'=>'stories',         'label'=>'Réponses à vos stories',                 'icon'=>'⭕'],
            ],
            'social' => [
                ['key'=>'friend_requests', 'label'=>'Demandes d\'amitié',                    'icon'=>'👥'],
                ['key'=>'new_followers',   'label'=>'Nouveaux abonnés',                      'icon'=>'➕'],
                ['key'=>'birthdays',       'label'=>'Anniversaires d\'amis',                  'icon'=>'🎂'],
            ],
            'content' => [
                ['key'=>'new_posts',       'label'=>'Nouvelles publications de vos amis et abonnements', 'icon'=>'📰'],
                ['key'=>'followed_hashtags','label'=>'Nouveautés des #hashtags suivis',          'icon'=>'#️⃣'],
                ['key'=>'lives',           'label'=>'Lives de vos amis/pages',               'icon'=>'🔴'],
                ['key'=>'events',          'label'=>'Rappels d\'événements',                  'icon'=>'📅'],
                ['key'=>'group_activity',  'label'=>'Activité dans vos groupes',             'icon'=>'🏘️'],
                ['key'=>'marketplace',     'label'=>'Offres sur vos annonces',               'icon'=>'🛍️'],
                ['key'=>'jobs',            'label'=>'Candidatures et offres d\'emploi',      'icon'=>'💼'],
                ['key'=>'page_updates',    'label'=>'Publications des pages suivies et équipe de page','icon'=>'📄'],
                ['key'=>'games',           'label'=>'Défis de jeu',                          'icon'=>'♟️'],
            ],
            'money' => [
                ['key'=>'payments',        'label'=>'Transactions Attasa Pay',               'icon'=>'💳'],
                ['key'=>'ads_updates',     'label'=>'Mises à jour campagnes publicitaires',  'icon'=>'📣'],
                ['key'=>'creator_earnings','label'=>'Revenus créateur',                      'icon'=>'⭐'],
            ],
        ] as $group => $items)
        <div class="mb-6">
            <h3 class="text-sm font-bold uppercase tracking-wide text-muted mb-3">{{ ucfirst($group === 'general' ? 'Général' : ($group === 'social' ? 'Social' : ($group === 'content' ? 'Contenu' : 'Monétisation'))) }}</h3>
            <div class="space-y-3">
                <div class="flex items-center justify-end gap-6 text-xs text-muted pr-1" aria-hidden="true"><span class="w-10 text-center">{{ __('E-mail') }}</span><span class="w-10 text-center">{{ __('Push') }}</span><span class="w-12 text-center">{{ __('Appli') }}</span></div>
                @foreach($items as $item)
                <div class="flex items-center justify-between py-2 border-b last:border-0" style="border-color:var(--c-border)">
                    <div class="flex items-center gap-2">
                        <span class="text-muted"><x-icon :name="$item['icon']" class="w-5 h-5" /></span>
                        <span class="text-sm">{{ $item['label'] }}</span>
                    </div>
                    <div class="flex items-center gap-6">
                        @if($item['key'] === 'messages')
                            <span class="w-10"></span>
                            <label class="w-10 flex justify-center"><input type="checkbox" :checked="prefs['messages']!==false" @change="prefs['messages']=$event.target.checked" aria-label="Push : {{ $item['label'] }}" data-pref="push_messages"></label>
                            <span class="w-12"></span>
                        @else
                            <label class="w-10 flex justify-center"><input type="checkbox" :checked="wants('email','{{ $item['key'] }}')" :disabled="prefs['{{ $item['key'] }}']===false" @change="prefs['email_{{ $item['key'] }}']=$event.target.checked" aria-label="E-mail : {{ $item['label'] }}" data-pref="email_{{ $item['key'] }}"></label>
                            <label class="w-10 flex justify-center"><input type="checkbox" :checked="wants('push','{{ $item['key'] }}')" :disabled="prefs['{{ $item['key'] }}']===false" @change="prefs['push_{{ $item['key'] }}']=$event.target.checked" aria-label="Push : {{ $item['label'] }}" data-pref="push_{{ $item['key'] }}"></label>
                            <label class="toggle w-12">
                                <input type="checkbox" :checked="prefs['{{ $item['key'] }}']!==false" @change="prefs['{{ $item['key'] }}']=$event.target.checked" aria-label="Dans l'application : {{ $item['label'] }}">
                                <div class="toggle-track"></div>
                                <div class="toggle-thumb"></div>
                            </label>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endforeach
        <button type="submit" class="btn btn-primary" :class="saving?'opacity-75':''">
            <span x-show="saving" class="spinner spinner-sm" style="border-top-color:white"></span>
            <span x-show="!saving">{{ __('Sauvegarder') }}</span>
        </button>
        </form>
    </div>
<script>
function notifPrefs(prefs, emailOn, pushOff, vapid) {
    const b64 = (v) => { const p = '='.repeat((4 - v.length % 4) % 4), r = atob((v + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(r, c => c.charCodeAt(0)); };
    return {
        prefs, vapid, saving: false, busy: false, subscribed: false, deviceMsg: '',
        supported: 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window,
        wants(canal, key) {
            const v = this.prefs[canal + '_' + key];
            if (v !== undefined && v !== null) return !!v;
            return canal === 'email' ? emailOn.includes(key) : !pushOff.includes(key);
        },
        async init() {
            if (!this.vapid) return;
            if (!this.supported) { this.deviceMsg = "Ce navigateur ne gère pas les notifications push."; return; }
            if (Notification.permission === 'denied') { this.deviceMsg = "Les notifications sont bloquées pour ce site dans votre navigateur."; return; }
            try {
                const reg = await navigator.serviceWorker.getRegistration('/');
                this.subscribed = !!(reg && await reg.pushManager.getSubscription());
            } catch (e) {}
            this.deviceMsg = this.subscribed ? "Activées sur cet appareil." : "Désactivées sur cet appareil.";
        },
        async toggleDevice() {
            this.busy = true;
            try {
                const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
                await navigator.serviceWorker.ready;
                let sub = await reg.pushManager.getSubscription();
                if (this.subscribed) {
                    if (sub) { await window.act('/push/subscribe', 'DELETE', { endpoint: sub.endpoint }).catch(() => {}); await sub.unsubscribe(); }
                    this.subscribed = false; this.deviceMsg = 'Désactivées sur cet appareil.';
                } else {
                    if (await Notification.requestPermission() !== 'granted') { this.deviceMsg = "Autorisation refusée : activez les notifications pour ce site dans votre navigateur."; return; }
                    sub = sub || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(this.vapid) });
                    await window.act('/push/subscribe', 'POST', sub.toJSON());
                    this.subscribed = true; this.deviceMsg = 'Activées sur cet appareil.';
                }
            } catch (e) { this.deviceMsg = "Impossible de modifier l'abonnement : " + (e.message || e); }
            finally { this.busy = false; }
        },
    };
}
</script>
