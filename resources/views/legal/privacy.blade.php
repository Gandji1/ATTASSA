@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', "Politique de confidentialité")
@section('content')
@php $contact = config('mail.from.address'); $nom = config('app.name'); @endphp
<div class="max-w-3xl mx-auto px-4 py-8">
    <h1 class="text-3xl font-bold mb-1">{{ __('Politique de confidentialité') }}</h1>
    <p class="text-xs text-muted mb-4">{{ __('Version') }} {{ \App\Models\CookieConsent::POLICY_VERSION }}</p>
    <div class="card card-body text-sm leading-relaxed space-y-4" data-legal="privacy">
        <section><h2 class="font-bold text-base mb-1">{{ __('1. Qui est responsable de vos données ?') }}</h2>
            <p>{{ $nom }} {{ __('(« nous ») est responsable du traitement des données décrites ci-dessous. Pour toute question ou pour exercer vos droits :') }} <a class="underline" href="mailto:{{ $contact }}">{{ $contact }}</a>.</p></section>

        <section><h2 class="font-bold text-base mb-1">{{ __('2. Les données que nous traitons') }}</h2>
            <ul class="list-disc pl-5 space-y-1 text-muted">
                <li><strong>{{ __('Compte et profil') }}</strong> {{ __(': nom, adresse e-mail, mot de passe (conservé uniquement sous forme chiffrée irréversible), téléphone, date de naissance, genre, ville, photo, biographie, paramètres de confidentialité.') }}</li>
                <li><strong>{{ __('Contenus') }}</strong> {{ __(': publications, commentaires, réactions, stories, reels, messages (privés et de groupe), fichiers, annonces, avis, événements, pages et groupes.') }}</li>
                <li><strong>{{ __('Portefeuille et paiements') }}</strong> {{ __(': solde, transactions, demandes de retrait, moyens de réception (numéro Mobile Money ou compte bancaire, conservés chiffrés). Nous ne conservons') }} <strong>{{ __('aucun numéro de carte bancaire') }}</strong> {{ __(': les recharges passent par notre prestataire de paiement.') }}</li>
                <li><strong>{{ __('Sécurité') }}</strong> {{ __(': adresse IP et appareil des connexions, appareils de confiance, double authentification, journal des actions sensibles, signalements, sanctions.') }}</li>
                <li><strong>{{ __('Publicité') }}</strong> {{ __(': impressions et clics sur les publicités, rattachés à votre compte pour facturer l\'annonceur et éviter la fraude ; votre choix de personnalisation.') }}</li>
            </ul></section>

        <section><h2 class="font-bold text-base mb-1">{{ __('3. Pourquoi et sur quelle base ?') }}</h2>
            <ul class="list-disc pl-5 space-y-1 text-muted">
                <li><strong>{{ __('Exécution du service') }}</strong> {{ __('(contrat) : créer votre compte, afficher votre fil, acheminer vos messages, gérer votre portefeuille.') }}</li>
                <li><strong>{{ __('Sécurité et lutte contre la fraude') }}</strong> {{ __('(intérêt légitime) : limitation du débit, appareils de confiance, modération, filtre de mots interdits.') }}</li>
                <li><strong>{{ __('Obligations légales') }}</strong> {{ __(': conservation des écritures financières.') }}</li>
                <li><strong>{{ __('Consentement') }}</strong> {{ __(': publicité personnalisée (ciblage selon votre genre, votre âge et votre ville). Vous pouvez le donner ou le retirer à tout moment, sans conséquence sur l\'accès au service ; sans consentement, vous voyez des publicités non ciblées.') }}</li>
            </ul></section>

        <section><h2 class="font-bold text-base mb-1">{{ __('4. Qui reçoit vos données ?') }}</h2>
            <p class="text-muted">Nous ne vendons pas vos données. Elles sont traitées par des sous-traitants techniques, uniquement pour faire fonctionner le service : hébergement de l'application et de la base de données, stockage des fichiers, envoi d'e-mails, prestataire de paiement (CinetPay) pour les recharges et paiements, service de visioconférence (LiveKit) pour les appels et les lives, et, si vous les utilisez, la connexion avec Google ou Apple et les défis d'échecs Lichess. Ces prestataires peuvent être situés hors de votre pays ; ils ne reçoivent que les données nécessaires à leur mission. Les annonceurs ne reçoivent jamais vos données personnelles : ils ne voient que des statistiques agrégées. Si vous activez les notifications push, le texte de la notification transite, chiffré, par le service de notification de votre navigateur (Google, Mozilla, Apple…), qui ne peut pas le lire ; vous pouvez les désactiver à tout moment dans Paramètres → Notifications, comme les e-mails de notification. Pour les appels à deux, la voix et l'image passent, lorsque les deux réseaux le permettent, directement d'un appareil à l'autre sans traverser nos serveurs : comme sur les messageries courantes, votre correspondant peut alors connaître l'adresse réseau (IP) de votre appareil. Des serveurs publics de Google et de Cloudflare reçoivent cette adresse pour trouver le chemin direct ; ils ne reçoivent ni la voix ni l'image.</p></section>

        <section><h2 class="font-bold text-base mb-1">{{ __('5. Combien de temps ?') }}</h2>
            <ul class="list-disc pl-5 space-y-1 text-muted">
                <li>{{ __('Vos données de compte et vos contenus sont conservés tant que votre compte existe, puis effacés à sa suppression (fichiers compris).') }}</li>
                <li>{{ __('Les') }} <strong>{{ __('écritures financières') }}</strong> {{ __('et les') }} <strong>{{ __('dossiers de sécurité') }}</strong> {{ __('(signalements, sanctions, recours) sont conservés pour nos obligations comptables et la sécurité de la plateforme, mais rattachés à un compte anonymisé qui ne contient plus aucune donnée d\'identité.') }}</li>
                <li>{{ __('Les messages éphémères et les stories sont supprimés à leur expiration.') }}</li>
                <li>{{ __('Les sauvegardes techniques de la base sont renouvelées quotidiennement et les plus anciennes sont supprimées (') }}{{ (int) config('backup.keep') }} {{ __('jours conservés).') }}</li>
                <li>{{ __('Le journal des consentements est conservé aussi longtemps que nécessaire pour prouver votre choix.') }}</li>
            </ul></section>

        <section><h2 class="font-bold text-base mb-1">{{ __('6. Vos droits') }}</h2>
            <p class="text-muted">{{ __('Vous pouvez à tout moment : accéder à vos données et les') }} <strong>{{ __('exporter') }}</strong> {{ __('(Paramètres → Mes données), les') }} <strong>{{ __('rectifier') }}</strong> {{ __('(Paramètres → Compte),') }} <strong>{{ __('supprimer votre compte') }}</strong> {{ __('(Paramètres → Supprimer le compte), vous opposer à un traitement ou en demander la limitation (en nous écrivant), retirer votre consentement (lien « Mes choix » ou page') }} <a class="underline" href="{{ route('cookies') }}">{{ __('Cookies') }}</a>{{ __('). Si vous estimez que vos droits ne sont pas respectés, vous pouvez saisir l\'autorité de protection des données de votre pays.') }}</p></section>

        <section><h2 class="font-bold text-base mb-1">{{ __('7. Mineurs') }}</h2>
            <p class="text-muted">{{ __('Le service s\'adresse aux personnes de 13 ans et plus. Si vous pensez qu\'un enfant plus jeune a créé un compte, écrivez-nous : nous le supprimerons.') }}</p></section>

        <section><h2 class="font-bold text-base mb-1">{{ __('8. Cookies') }}</h2>
            <p class="text-muted">{{ __('Le détail des cookies et le réglage de vos choix sont sur la page') }} <a class="underline" href="{{ route('cookies') }}">{{ __('Cookies') }}</a>.</p></section>

        <p class="text-xs text-muted">{{ __('Dernière mise à jour : version') }} {{ \App\Models\CookieConsent::POLICY_VERSION }}{{ __('. Nous vous informerons des changements importants.') }}</p>
    </div>
</div>
@endsection
