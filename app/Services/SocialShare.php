<?php

namespace App\Services;

use App\Models\MarketplaceListing;
use App\Models\Post;
use Illuminate\Support\Str;

/**
 * Tout ce qu'il faut pour envoyer une publication ou une annonce vers l'extérieur
 * (Facebook, WhatsApp, X, Telegram…) : adresse publique, titre, texte commercial
 * et image d'aperçu.
 *
 * Les réseaux sociaux ne sont pas connectés au site : ils vont lire eux-mêmes la
 * page partagée. Elle doit donc être consultable sans compte et porter les balises
 * Open Graph. C'est le rôle de ShareController et des vues resources/views/share.
 */
class SocialShare
{
    /** Adresse publique à envoyer sur les réseaux. */
    public function url(Post|MarketplaceListing $subject): string
    {
        return $subject instanceof MarketplaceListing
            ? route('share.listing', $subject)
            : route('share.post', $subject);
    }

    /** Image d'aperçu (1200×630) affichée par le réseau social. */
    public function imageUrl(Post|MarketplaceListing $subject): string
    {
        $version = optional($subject->updated_at)->timestamp ?: 0;

        return $subject instanceof MarketplaceListing
            ? route('share.listing.image', ['listing' => $subject, 'v' => $version])
            : route('share.post.image', ['post' => $subject, 'v' => $version]);
    }

    /** Titre court, repris par Facebook en gras au-dessus de l'aperçu. */
    public function title(Post|MarketplaceListing $subject): string
    {
        if ($subject instanceof MarketplaceListing) {
            return Str::limit($subject->title, 70);
        }

        $auteur = $subject->user?->full_name ?: config('app.name');
        $texte  = trim((string) $subject->content);

        return $texte !== '' ? Str::limit($texte, 70) : "Publication de {$auteur}";
    }

    /**
     * Texte d'accroche sous le titre.
     *
     * Pour une annonce, c'est un message commercial : prix, lieu, état, et une
     * invitation à agir. C'est lui qui doit donner envie de cliquer.
     */
    public function description(Post|MarketplaceListing $subject): string
    {
        if ($subject instanceof Post) {
            $texte = trim((string) $subject->content);

            return $texte !== ''
                ? Str::limit($texte, 180)
                : 'Rejoignez '.config('app.name').' pour voir cette publication et réagir.';
        }

        $morceaux = [$this->price($subject)];

        if ($etat = $this->condition($subject)) {
            $morceaux[] = $etat;
        }
        if ($subject->location_name) {
            $morceaux[] = $subject->location_name;
        }
        if ($subject->price_negotiable) {
            $morceaux[] = 'prix négociable';
        }

        $entete = implode(' · ', $morceaux);
        $detail = Str::limit(trim((string) $subject->description), 90);

        return trim($entete.($detail !== '' ? ' — '.$detail : '').' '.$this->callToAction($subject));
    }

    /**
     * Message prêt à coller dans WhatsApp : accroche, prix, puis le lien.
     * WhatsApp affiche l'aperçu à partir du lien placé en fin de message.
     */
    public function whatsappText(Post|MarketplaceListing $subject): string
    {
        $url = $this->url($subject);

        if ($subject instanceof Post) {
            return $this->title($subject)."\n".$url;
        }

        $lignes = [
            '🛍️ '.$subject->title,
            '💰 '.$this->price($subject).($subject->price_negotiable ? ' (négociable)' : ''),
        ];

        if ($subject->location_name) {
            $lignes[] = '📍 '.$subject->location_name;
        }

        $lignes[] = $this->callToAction($subject);
        $lignes[] = $url;

        return implode("\n", $lignes);
    }

    /** Prix formaté, ou « Gratuit » quand il est nul. */
    public function price(MarketplaceListing $listing): string
    {
        $montant = (float) $listing->price;

        return $montant <= 0
            ? 'Gratuit'
            : number_format($montant, 0, ',', ' ').' '.($listing->currency ?: 'XOF');
    }

    /** État du produit en toutes lettres. */
    public function condition(MarketplaceListing $listing): ?string
    {
        return [
            'new'      => 'neuf',
            'like_new' => 'comme neuf',
            'good'     => 'bon état',
            'fair'     => 'état correct',
            'poor'     => 'à rénover',
        ][$listing->condition] ?? null;
    }

    /**
     * Invitation à agir, choisie d'après l'annonce pour éviter la répétition
     * quand plusieurs annonces sont partagées côte à côte.
     */
    public function callToAction(MarketplaceListing $listing): string
    {
        $phrases = [
            'À saisir sur '.config('app.name').' !',
            'Disponible maintenant sur '.config('app.name').'.',
            'Faites votre offre sur '.config('app.name').'.',
            'Contactez le vendeur sur '.config('app.name').'.',
        ];

        return $phrases[$listing->id % count($phrases)];
    }

    /**
     * Adresses des boutons de partage.
     *
     * @return array<string, array{label: string, url: string, emoji: string}>
     */
    public function targets(Post|MarketplaceListing $subject): array
    {
        $url   = $this->url($subject);
        $texte = $subject instanceof MarketplaceListing
            ? $this->whatsappText($subject)
            : $this->title($subject);

        return [
            'whatsapp' => [
                'label' => 'WhatsApp',
                'emoji' => '💬',
                'url'   => 'https://wa.me/?text='.rawurlencode($texte),
            ],
            'facebook' => [
                'label' => 'Facebook',
                'emoji' => '📘',
                'url'   => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url),
            ],
            'x' => [
                'label' => 'X',
                'emoji' => '✖️',
                'url'   => 'https://twitter.com/intent/tweet?text='.rawurlencode($this->title($subject)).'&url='.rawurlencode($url),
            ],
            'telegram' => [
                'label' => 'Telegram',
                'emoji' => '✈️',
                'url'   => 'https://t.me/share/url?url='.rawurlencode($url).'&text='.rawurlencode($this->title($subject)),
            ],
        ];
    }
}
