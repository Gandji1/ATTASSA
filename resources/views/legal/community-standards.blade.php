@extends('layouts.app')
@section('title','Normes communautaires')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-8">
    <h1 class="text-3xl font-bold mb-2">{{ __('Normes communautaires') }}</h1>
    <p class="text-muted mb-8">{{ __('Nos valeurs et règles pour une communauté saine et respectueuse.') }}</p>
    @foreach([
        ['icon'=>'🤝','title'=>'Respect mutuel','content'=>'Traitez tous les membres avec respect. Les attaques personnelles, le harcèlement et la discrimination ne sont pas tolérés, quelles que soient les origines, l\'identité de genre, la religion ou l\'orientation sexuelle.'],
        ['icon'=>'✅','title'=>'Authenticité','content'=>'Soyez vous-même. Les faux comptes, l\'usurpation d\'identité et la désinformation délibérée sont interdits. Attasa est un espace de connexions authentiques.'],
        ['icon'=>'🛡️','title'=>'Sécurité','content'=>'Nous ne tolérons pas le contenu qui met en danger la sécurité des personnes : menaces, incitation à la violence, contenu impliquant des mineurs, ou partage d\'informations personnelles sans consentement.'],
        ['icon'=>'🚫','title'=>'Contenu interdit','content'=>'Sont strictement interdits : nudité non sollicitée, violence gratuite, spam, arnaques, activités illégales, vente d\'articles prohibés, propagande terroriste ou extrémiste.'],
        ['icon'=>'💬','title'=>'Discours haineux','content'=>'Le discours haineux basé sur la race, l\'ethnie, la religion, l\'origine nationale, le genre, l\'orientation sexuelle, le handicap ou la maladie est interdit.'],
        ['icon'=>'©️','title'=>'Propriété intellectuelle','content'=>'Ne publiez pas de contenu qui viole les droits d\'auteur ou de marque déposée. Signalez tout contenu qui viole vos droits.'],
        ['icon'=>'🔔','title'=>'Signalements','content'=>'Si vous voyez un contenu qui enfreint ces règles, signalez-le. Notre équipe de modération examine chaque signalement sérieusement et agit en conséquence.'],
        ['icon'=>'⚖️','title'=>'Conséquences','content'=>'Les violations de ces normes peuvent entraîner : suppression du contenu, avertissement, suspension temporaire ou bannissement définitif selon la gravité.'],
    ] as $section)
    <div class="card card-body mb-4">
        <h3 class="font-bold text-lg mb-2">{{ $section['icon'] }} {{ $section['title'] }}</h3>
        <p class="text-sm text-muted leading-relaxed">{{ $section['content'] }}</p>
    </div>
    @endforeach
    <div class="card card-body bg-surface mt-6">
        <p class="text-sm text-muted text-center">Ces normes sont en vigueur depuis le 1er janvier 2024. Dernière mise à jour : {{ now()->format('d M Y') }}.</p>
        <p class="text-sm text-muted text-center mt-2">{{ __('Des questions ?') }} <a href="mailto:support@attasabook.com" class="text-accent hover:underline">{{ __('Contactez notre équipe') }}</a></p>
    </div>
</div>
@endsection
