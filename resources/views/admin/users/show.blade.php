@extends('layouts.app')
@section('title','Fiche membre')
@section('content')
@php
    $genres = ['male' => 'Homme', 'female' => 'Femme', 'other' => 'Autre', 'prefer_not_to_say' => 'Non précisé'];
    $roles = ['super-admin' => 'Super-admin', 'admin' => 'Administrateur', 'moderator' => 'Modérateur', 'user' => 'Membre'];
    $interets = collect((array) $membre->interests)->map(fn ($k) => config("targeting.interests.$k.0"))->filter();
    $sections = [
        'Contact' => [
            'Téléphone' => $membre->phone,
            'Adresse e-mail' => $membre->email ? $membre->email.($membre->email_verified_at ? ' (vérifiée)' : ' (non vérifiée)') : null,
        ],
        'Lieu' => [
            'Pays' => \App\Support\Pays::nom($membre->country),
            'Région' => implode(', ', $regions),
            'Ville actuelle' => $membre->current_city,
            'Ville natale' => $membre->hometown,
        ],
        'Identité' => [
            'Prénom' => $membre->first_name,
            'Nom' => $membre->last_name,
            'Nom d\'utilisateur' => '@'.$membre->username,
            'Genre' => $genres[$membre->gender] ?? null,
            'Date de naissance' => $membre->birth_date ? $membre->birth_date->format('d/m/Y').' ('.$membre->birth_date->age.' ans)' : null,
            'Situation amoureuse' => $membre->relationship_status,
            'Biographie' => $membre->bio,
            'Site web' => $membre->website,
            'Centres d\'intérêt' => $interets->implode(', '),
        ],
        'Compte' => [
            'Inscrit le' => $membre->created_at->format('d/m/Y à H:i'),
            'Dernière activité' => $membre->last_seen_at?->format('d/m/Y à H:i'),
            'Rôle' => $roles[$membre->roles->first()?->name ?? 'user'] ?? $membre->roles->first()?->name,
            'Type de compte' => $membre->account_type,
            'Langue' => $membre->language,
            'Vérifié' => $membre->is_verified ? 'Oui' : 'Non',
            'Double authentification' => $membre->two_factor_confirmed_at ? 'Activée' : 'Non',
            'Connexion sociale' => $membre->socialAccounts->pluck('provider')->map(fn ($p) => ucfirst($p))->implode(', '),
            'État' => $membre->is_banned ? 'Suspendu'.($membre->banned_until ? ' jusqu\'au '.$membre->banned_until->format('d/m/Y') : '').' : '.$membre->ban_reason : ($membre->is_active ? 'Actif' : 'Désactivé par le membre'),
        ],
        'Activité' => [
            'Publications' => $membre->posts_count, 'Vidéos courtes' => $membre->reels_count, 'Lives' => $membre->lives_count,
            'Amis' => $amis, 'Abonnés' => $membre->followers_count, 'Abonnements' => $membre->following_count,
            'Annonces Marketplace' => $membre->marketplace_listings_count,
            'Solde du portefeuille' => number_format((float) ($membre->wallet?->balance ?? 0), 0, ',', ' ').' XOF',
            'dont dotation de bienvenue' => number_format((float) ($membre->wallet?->dotation_balance ?? 0), 0, ',', ' ').' XOF',
        ],
    ];
@endphp
<div class="max-w-3xl mx-auto px-4 py-6 space-y-4" data-fiche-membre>
    <a href="{{ route('admin.users.index') }}" class="text-sm text-primary">{{ __('← Tous les membres') }}</a>
    <div class="card card-body flex items-center gap-3">
        <img src="{{ $membre->avatar_url }}" class="avatar avatar-lg" alt="">
        <div class="flex-1"><h1 class="text-xl font-bold">{{ $membre->full_name }}</h1><p class="text-sm text-muted">{{ '@'.$membre->username }}</p></div>
        <a href="{{ route('profile.show', $membre->username) }}" class="btn btn-ghost">{{ __('Voir le profil') }}</a>
    </div>
    @foreach($sections as $titre => $lignes)
    <div class="card card-body">
        <h2 class="font-bold mb-2">{{ __($titre) }}</h2>
        <dl class="text-sm">
            @foreach($lignes as $nom => $valeur)
            <div class="flex gap-3 py-1 border-b" style="border-color:var(--c-border)">
                <dt class="w-44 shrink-0 text-muted">{{ __($nom) }}</dt>
                <dd class="flex-1" style="overflow-wrap:anywhere">{{ ($valeur === null || $valeur === '') ? '—' : $valeur }}</dd>
            </div>
            @endforeach
        </dl>
    </div>
    @endforeach
    @if($membre->workEducation->isNotEmpty())
    <div class="card card-body">
        <h2 class="font-bold mb-2">{{ __('Études et travail') }}</h2>
        @foreach($membre->workEducation as $w)
        <p class="text-sm py-1">{{ __($w->type === 'work' ? 'Travail' : 'Études') }} : {{ collect([$w->position_or_degree, $w->organization, $w->location])->filter()->implode(' · ') }}</p>
        @endforeach
    </div>
    @endif
    @if($membre->warnings->isNotEmpty())
    <div class="card card-body">
        <h2 class="font-bold mb-2">{{ __('Avertissements') }}</h2>
        @foreach($membre->warnings as $a)
        <p class="text-sm py-1">{{ $a->created_at->format('d/m/Y') }} — {{ $a->reason }} <span class="text-muted">({{ $a->issuedBy?->full_name }})</span></p>
        @endforeach
    </div>
    @endif
</div>
@endsection
