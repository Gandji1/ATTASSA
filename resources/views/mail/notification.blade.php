<x-mail::message>
# {{ $texte }}

<x-mail::button :url="$lien">
Ouvrir {{ config('app.name') }}
</x-mail::button>

<small>Vous recevez cet e-mail parce que vous l'avez activé dans vos réglages de notification.
[Ne plus recevoir ce type d'e-mail]({{ $desinscription }}) · [Gérer mes notifications]({{ url('/settings') }})</small>
</x-mail::message>
