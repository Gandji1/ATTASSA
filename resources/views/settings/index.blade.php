@extends('layouts.app')
@section('title','Paramètres')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6" x-data="{tab:'account'}">
    <h1 class="text-2xl font-bold mb-6">Paramètres</h1>
    <div class="flex gap-6">
        {{-- Menu latéral --}}
        <div class="w-56 flex-shrink-0">
            <nav class="card space-y-1 p-2">
                @foreach(['account'=>'Compte','privacy'=>'Confidentialité','notifications'=>'Notifications','security'=>'Sécurité & 2FA','theme'=>'Apparence','language'=>'Langue','sessions'=>'Sessions actives','delete'=>'Supprimer le compte'] as $key=>$label)
                <button @click="tab='{{ $key }}'" :class="tab==='{{ $key }}'?'sidebar-link active':'sidebar-link'" class="w-full text-left">{{ $label }}</button>
                @endforeach
            </nav>
        </div>
        {{-- Contenu --}}
        <div class="flex-1">
            {{-- Compte --}}
            <div x-show="tab==='account'" class="card space-y-4">
                <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">Informations du compte</h2>
                <form id="account-form" onsubmit="event.preventDefault();const fd=new FormData(this);fetch('/profile',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}','X-HTTP-Method-Override':'PUT'},body:fd}).then(r=>r.json()).then(d=>alert('Sauvegardé !'))">
                    @csrf @method('PUT')
                    <div class="grid grid-cols-2 gap-4">
                        <div><label class="text-sm font-medium text-muted mb-1 block">Prénom</label><input type="text" name="first_name" value="{{ auth()->user()->first_name }}" class="input-field"></div>
                        <div><label class="text-sm font-medium text-muted mb-1 block">Nom</label><input type="text" name="last_name" value="{{ auth()->user()->last_name }}" class="input-field"></div>
                    </div>
                    <div><label class="text-sm font-medium text-muted mb-1 block">Nom d'utilisateur</label><input type="text" name="username" value="{{ auth()->user()->username }}" class="input-field" placeholder="@username"></div>
                    <div><label class="text-sm font-medium text-muted mb-1 block">Bio</label><textarea name="bio" class="textarea-field" rows="3">{{ auth()->user()->bio }}</textarea></div>
                    <button type="submit" class="btn-primary">Sauvegarder</button>
                </form>
            </div>
            {{-- Confidentialité --}}
            <div x-show="tab==='privacy'" x-cloak class="card space-y-4">
                <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">Confidentialité</h2>
                <a href="{{ route('verification.create') }}" class="block p-3 rounded-xl bg-surface text-sm">✔️ {{ auth()->user()->is_verified ? 'Votre compte est vérifié' : 'Demander le badge de vérification' }} →</a>
                <form onsubmit="event.preventDefault();fetch('/settings/privacy',{method:'PUT',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify(Object.fromEntries(new FormData(this)))}).then(()=>alert('Sauvegardé !'))">
                    @csrf
                    @foreach(['privacy_profile'=>'Qui voit mon profil ?','privacy_friends'=>'Qui voit mes amis ?','privacy_posts_default'=>'Confidentialité des publications par défaut'] as $field=>$label)
                    <div><label class="text-sm font-medium block mb-1">{{ $label }}</label>
                    <select name="{{ $field }}" class="input-field"><option value="public" {{ auth()->user()->$field==='public'?'selected':'' }}>Public</option><option value="friends" {{ auth()->user()->$field==='friends'?'selected':'' }}>Amis</option><option value="only_me" {{ auth()->user()->$field==='only_me'?'selected':'' }}>Moi uniquement</option></select></div>
                    @endforeach
                    @foreach(['show_online_status'=>'Afficher mon statut « en ligne »','show_read_receipts'=>'Accusés de lecture (messages « vu »)'] as $field=>$label)
                    <div><label class="text-sm font-medium block mb-1">{{ $label }}</label>
                    <select name="{{ $field }}" class="input-field"><option value="1" {{ auth()->user()->$field ? 'selected':'' }}>Activé</option><option value="0" {{ auth()->user()->$field ? '':'selected' }}>Désactivé</option></select></div>
                    @endforeach
                    <p class="text-xs text-muted">Si vous désactivez les accusés de lecture, vous ne verrez pas non plus ceux des autres.</p>
                    <button type="submit" class="btn-primary">Sauvegarder</button>
                </form>
            </div>
            {{-- Sécurité --}}
            <div x-show="tab==='security'" x-cloak class="card space-y-6">
                <h2 class="text-lg font-bold border-b pb-3" style="border-color:var(--c-border)">Sécurité & 2FA</h2>
                <div>
                    <h3 class="font-semibold mb-3">Changer le mot de passe</h3>
                    <form class="space-y-3" onsubmit="event.preventDefault();fetch('/settings/password',{method:'PUT',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({current_password:this.querySelector('[name=current_password]').value,password:this.querySelector('[name=password]').value,password_confirmation:this.querySelector('[name=password_confirmation]').value})}).then(r=>r.ok?alert('Mot de passe modifié !'):alert('Erreur'))">
                        <input type="password" name="current_password" placeholder="Mot de passe actuel" class="input-field">
                        <input type="password" name="password" placeholder="Nouveau mot de passe" class="input-field">
                        <input type="password" name="password_confirmation" placeholder="Confirmer" class="input-field">
                        <button type="submit" class="btn-primary">Modifier</button>
                    </form>
                </div>
                <div class="border-t pt-4" style="border-color:var(--c-border)">
                    <h3 class="font-semibold mb-2">Authentification à deux facteurs</h3>
                    <p class="text-sm text-muted mb-3">{{ auth()->user()->two_factor_enabled ? 'La 2FA est activée sur votre compte.' : 'Protégez votre compte avec une 2ème couche de sécurité.' }}</p>
                    @if(!auth()->user()->two_factor_enabled)
                    <button onclick="fetch('/settings/2fa/enable',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(r=>r.json()).then(d=>{document.getElementById('qr-img').src=d.qr_url;document.getElementById('qr-section').style.display='block'})" class="btn-accent">Activer la 2FA</button>
                    <div id="qr-section" style="display:none" class="mt-4 p-4 bg-surface rounded-xl text-center">
                        <img id="qr-img" class="mx-auto mb-3 w-40 h-40">
                        <p class="text-sm mb-3">Scannez avec Google Authenticator, puis entrez le code :</p>
                        <input type="text" id="fa-code" placeholder="000000" class="input-field text-center w-40 mx-auto mb-3">
                        <button onclick="fetch('/settings/2fa/confirm',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({code:document.getElementById('fa-code').value})}).then(r=>r.json()).then(d=>alert('2FA activée ! Codes de secours : '+d.recovery_codes.join(', ')))" class="btn-primary">Confirmer</button>
                    </div>
                    @else
                    <button onclick="const p=prompt('Entrez votre mot de passe pour désactiver la 2FA :');if(p)fetch('/settings/2fa',{method:'DELETE',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({password:p})})" class="btn-ghost text-red-500">Désactiver la 2FA</button>
                    @endif
                </div>
            </div>
            {{-- Thème --}}
            <div x-show="tab==='theme'" x-cloak class="card">
                <h2 class="text-lg font-bold border-b pb-3 mb-4" style="border-color:var(--c-border)">Apparence</h2>
                <div class="grid grid-cols-2 gap-4">
                    <div class="border-2 rounded-xl p-4 cursor-pointer text-center transition" :class="$store.theme.current==='orange'?'border-orange-500':'border-surface'" style="border-color:var(--c-border)" @click="$store.theme.toggle('orange')">
                        <div class="w-12 h-12 rounded-full bg-orange-500 mx-auto mb-2 flex items-center justify-center text-white font-bold">A</div>
                        <p class="font-semibold">Thème Orange</p>
                        <p class="text-xs text-muted">Primaire orange · Accent bleu</p>
                    </div>
                    <div class="border-2 rounded-xl p-4 cursor-pointer text-center transition" :class="$store.theme.current==='blue'?'border-blue-500':''" style="border-color:var(--c-border)" @click="$store.theme.toggle('blue')">
                        <div class="w-12 h-12 rounded-full mx-auto mb-2 flex items-center justify-center text-white font-bold" style="background:#1877F2">A</div>
                        <p class="font-semibold">Thème Bleu</p>
                        <p class="text-xs text-muted">Primaire bleu · Accent orange</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
