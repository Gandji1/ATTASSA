<div class="card card-body" x-data='{ saving:false, prefs: @json((object) (auth()->user()->notification_preferences ?? [])) }'>
        <form @submit.prevent="saving=true;fetch('/settings/notifications',{method:'PUT',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({notifications:prefs})}).then(r=>{saving=false;window.toast(r.ok?'Préférences sauvegardées':'Échec de la sauvegarde',r.ok?'success':'error')})">
        @foreach([
            'general' => [
                ['key'=>'likes',           'label'=>'Réactions sur vos publications',        'icon'=>'❤️'],
                ['key'=>'comments',        'label'=>'Commentaires sur vos publications',      'icon'=>'💬'],
                ['key'=>'shares',          'label'=>'Partages de vos publications',           'icon'=>'🔁'],
                ['key'=>'tags',            'label'=>'Mentions et tags',                       'icon'=>'@️'],
                ['key'=>'calls',           'label'=>'Appels manqués',                         'icon'=>'📞'],
                ['key'=>'stories',         'label'=>'Réponses à vos stories',                 'icon'=>'⭕'],
            ],
            'social' => [
                ['key'=>'friend_requests', 'label'=>'Demandes d\'amitié',                    'icon'=>'👥'],
                ['key'=>'new_followers',   'label'=>'Nouveaux abonnés',                      'icon'=>'➕'],
                ['key'=>'birthdays',       'label'=>'Anniversaires d\'amis',                  'icon'=>'🎂'],
            ],
            'content' => [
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
                @foreach($items as $item)
                <div class="flex items-center justify-between py-2 border-b last:border-0" style="border-color:var(--c-border)">
                    <div class="flex items-center gap-2">
                        <span>{{ $item['icon'] }}</span>
                        <span class="text-sm">{{ $item['label'] }}</span>
                    </div>
                    <label class="toggle">
                        <input type="checkbox" :checked="prefs['{{ $item['key'] }}']!==false" @change="prefs['{{ $item['key'] }}']=$event.target.checked">
                        <div class="toggle-track"></div>
                        <div class="toggle-thumb"></div>
                    </label>
                </div>
                @endforeach
            </div>
        </div>
        @endforeach
        <button type="submit" class="btn btn-primary" :class="saving?'opacity-75':''">
            <span x-show="saving" class="spinner spinner-sm" style="border-top-color:white"></span>
            <span x-show="!saving">Sauvegarder</span>
        </button>
        </form>
    </div>

