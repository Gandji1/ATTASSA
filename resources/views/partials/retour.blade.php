{{-- Flèche de retour : discrète, opaque, présente sur toutes les pages sauf les 5 onglets principaux
     et les écrans immersifs (reels, vidéos, lives, stories, messagerie) qui ont déjà leur propre retour.
     Une page peut s'en passer en déclarant la section « no_back ».

     Sans JavaScript, le lien mène à la page parente (un cran plus haut dans l'adresse) ; avec
     JavaScript, il revient simplement à l'écran précédent, comme le bouton du téléphone. --}}
@php
    $onglets = ['feed.index', 'reels.index', 'lives.index', 'marketplace.index', 'friends.index', 'visiteur.home', 'login', 'register'];
    $route   = \Illuminate\Support\Facades\Route::currentRouteName();
    $afficher = ! View::hasSection('no_back') && ! in_array($route, $onglets, true) && request()->path() !== '/';

    // Repli sans JavaScript : la page d'où l'on vient (en-tête Referer du clic, jamais la session,
    // que les appels d'arrière-plan fausseraient), sinon le niveau au-dessus dans l'adresse.
    $parent = '/'.trim(implode('/', array_slice(explode('/', trim(request()->path(), '/')), 0, -1)), '/');
    $prec   = (string) request()->headers->get('referer');
    $memeSite = $prec !== '' && str_starts_with($prec, request()->getSchemeAndHttpHost())
        && rtrim(strtok($prec, '#'), '/') !== rtrim(request()->url(), '/');
    $retour = $memeSite ? $prec : url($parent);
@endphp
@if($afficher)
<div class="page-retour">
    <a href="{{ $retour }}" class="btn-retour" data-back aria-label="{{ __('Revenir à l\'écran précédent') }}">
        <x-icon name="arrow-left" class="w-5 h-5" />
        <span>{{ __('Retour') }}</span>
    </a>
</div>
@endif
