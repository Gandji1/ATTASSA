@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', "Conditions d'utilisation")
@section('content')
@php $contact = config('mail.from.address'); $nom = config('app.name'); @endphp
<div class="max-w-3xl mx-auto px-4 py-8">
    <h1 class="text-3xl font-bold mb-4">{{ __('Conditions d\'utilisation') }}</h1>
    <div class="card card-body text-sm leading-relaxed space-y-4" data-legal="terms">
        <section><h2 class="font-bold text-base mb-1">{{ __('1. Le service') }}</h2>
            <p class="text-muted">{{ $nom }} {{ __('est un réseau social : profils, publications, messages, groupes, pages, événements, marketplace, emplois, lives, jeux, portefeuille Attasa Pay, publicité et programme créateur. En créant un compte, vous acceptez ces conditions, la') }} <a class="underline" href="{{ route('privacy') }}">{{ __('politique de confidentialité') }}</a> {{ __('et les') }} <a class="underline" href="{{ route('community-standards') }}">{{ __('règles de la communauté') }}</a>.</p></section>
        <section><h2 class="font-bold text-base mb-1">{{ __('2. Votre compte') }}</h2>
            <p class="text-muted">{{ __('Vous devez avoir 13 ans révolus et fournir des informations exactes. Vous êtes responsable de la confidentialité de votre mot de passe et de votre code PIN ; prévenez-nous si vous soupçonnez un accès non autorisé. Un compte est personnel et ne peut pas être cédé.') }}</p></section>
        <section><h2 class="font-bold text-base mb-1">{{ __('3. Vos contenus') }}</h2>
            <p class="text-muted">Vous restez propriétaire de ce que vous publiez. Vous nous accordez le droit de l'héberger et de l'afficher aux personnes que vous avez choisies, uniquement pour faire fonctionner le service. Vous garantissez avoir les droits nécessaires sur ces contenus. Les contenus contraires aux règles de la communauté ou à la loi peuvent être masqués ou supprimés ; certains termes interdits peuvent être masqués automatiquement.</p></section>
        <section><h2 class="font-bold text-base mb-1">{{ __('4. Comportements interdits') }}</h2>
            <p class="text-muted">Harcèlement, menaces, haine, contenus sexuels impliquant des mineurs, usurpation d'identité, spam, fraude, tentative d'accès aux comptes d'autrui, contournement des limites techniques ou des mesures de sécurité, détournement des gains publicitaires ou créateur. Les manquements peuvent entraîner un avertissement, une suspension ou la fermeture du compte ; vous pouvez contester une sanction par le formulaire de recours.</p></section>
        <section><h2 class="font-bold text-base mb-1">{{ __('5. Portefeuille Attasa Pay') }}</h2>
            <p class="text-muted">Le portefeuille sert à régler des services sur la plateforme (abonnements de pages, billets, publicité, pourboires, achats) et à recevoir vos gains. Les recharges sont effectuées par notre prestataire de paiement ; les retraits vers un compte Mobile Money ou bancaire sont soumis à validation, dans les limites et délais affichés dans l'application. Le portefeuille n'est pas un compte bancaire et ne porte pas d'intérêts. Les opérations validées sont définitives sauf erreur ou fraude établie.</p></section>
        <section><h2 class="font-bold text-base mb-1">{{ __('6. Publicité, marketplace et programme créateur') }}</h2>
            <p class="text-muted">{{ __('Les annonceurs sont responsables de leurs publicités, qui sont examinées avant diffusion. Sur la marketplace et les offres d\'emploi, la transaction se fait entre membres :') }} {{ $nom }} {{ __('n\'est pas partie à la vente et ne garantit pas les annonces. Les gains créateurs dépendent des conditions d\'éligibilité affichées ; ils peuvent être suspendus en cas de fraude.') }}</p></section>
        <section><h2 class="font-bold text-base mb-1">{{ __('7. Disponibilité et responsabilité') }}</h2>
            <p class="text-muted">{{ __('Nous faisons le maximum pour assurer un service continu, sans pouvoir le garantir. Dans les limites permises par la loi, notre responsabilité est limitée aux dommages directs et prévisibles.') }}</p></section>
        <section><h2 class="font-bold text-base mb-1">{{ __('8. Fin du compte') }}</h2>
            <p class="text-muted">{{ __('Vous pouvez supprimer votre compte à tout moment depuis les paramètres (après avoir retiré votre solde). Nous pouvons suspendre ou fermer un compte en cas de manquement grave ou répété.') }}</p></section>
        <section><h2 class="font-bold text-base mb-1">{{ __('9. Contact') }}</h2>
            <p class="text-muted"><a class="underline" href="mailto:{{ $contact }}">{{ $contact }}</a></p></section>
    </div>
</div>
@endsection
