<?php
namespace App\Services;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOffer;
use App\Models\User;
use App\Notifications\MarketplaceOffer as OfferReceived;
use App\Notifications\MarketplaceOfferUpdated;
use Illuminate\Support\Facades\DB;

/**
 * Négociation d'une annonce : offre, acceptation, refus, contre-offre, retrait, clôture.
 * Chaque transition verrouille l'annonce pour éviter qu'une offre soit acceptée deux fois.
 */
class MarketplaceOfferService
{
    /** Message privé acheteur/vendeur (la négociation se prolonge dans la messagerie). */
    public function say(User $from, User $to, string $text, ?MarketplaceListing $listing = null): Conversation
    {
        // Avec une annonce : la discussion propre à cette annonce ; sinon la conversation privée habituelle.
        if ($listing) {
            $buyer = $listing->user_id === $from->id ? $to : $from;
            $conv = Conversation::forListing($listing, $buyer);
        } else {
            $conv = Conversation::privateBetween($from, $to);
        }
        $message = $conv->messages()->create(['sender_id' => $from->id, 'type' => 'text', 'content' => $text, 'sent_at' => now()]);
        broadcast(new MessageSent($message->load('sender')))->toOthers();
        return $conv;
    }

    private function money($v): string { return number_format((float) $v, 0, ',', ' ').' XOF'; }

    /** Premier contact acheteur → vendeur ; renvoie la conversation. */
    /**
     * @param bool $envoyer false : on ouvre seulement la discussion, l'acheteur écrira lui-même.
     */
    public function contact(MarketplaceListing $listing, User $buyer, ?string $text, bool $envoyer = true): Conversation
    {
        abort_if($listing->user_id === $buyer->id, 422, 'Ceci est votre propre annonce.');
        abort_if($buyer->isBlockedWith($listing->seller), 403, 'Contact impossible.');

        if (! $envoyer) {
            return Conversation::forListing($listing, $buyer);
        }

        $text = trim((string) $text) !== '' ? trim($text) : "Bonjour, votre annonce « {$listing->title} » est-elle toujours disponible ?";
        return $this->say($buyer, $listing->seller, $text, $listing);
    }

    public function make(MarketplaceListing $listing, User $buyer, float $amount, ?string $message): MarketplaceOffer
    {
        $offer = DB::transaction(function () use ($listing, $buyer, $amount, $message) {
            $locked = MarketplaceListing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->user_id === $buyer->id, 422, 'Vous ne pouvez pas faire une offre sur votre propre annonce.');
            abort_unless($locked->status === 'active', 422, "Cette annonce n'est plus disponible.");
            abort_unless($locked->price_negotiable, 422, 'Le prix de cette annonce n\'est pas négociable : contactez le vendeur.');
            abort_if($buyer->isBlockedWith($locked->seller), 403, 'Offre impossible.');
            abort_if(MarketplaceOffer::where('listing_id', $locked->id)->where('buyer_id', $buyer->id)->whereIn('status', MarketplaceOffer::OPEN)->exists(),
                422, 'Vous avez déjà une offre en cours sur cette annonce.');

            return MarketplaceOffer::create(['listing_id' => $locked->id, 'buyer_id' => $buyer->id, 'amount' => $amount, 'message' => $message, 'status' => 'pending']);
        });

        $conv = $this->say($buyer, $listing->seller, "💰 Offre de {$this->money($amount)} pour « {$listing->title} » (prix affiché : {$this->money($listing->price)})".($message ? "\n{$message}" : ''), $listing);
        $offer->update(['conversation_id' => $conv->id]);
        $listing->seller->notify(new OfferReceived($listing, $buyer, $amount));
        return $offer;
    }

    /**
     * @param 'accept'|'decline'|'counter'|'withdraw' $action
     */
    public function respond(MarketplaceOffer $offer, User $actor, string $action, ?float $counter = null, ?string $note = null): MarketplaceOffer
    {
        $listing = $offer->listing;
        $isSeller = $listing->user_id === $actor->id;
        $isBuyer = $offer->buyer_id === $actor->id;
        abort_unless($isSeller || $isBuyer, 403);

        $result = DB::transaction(function () use ($offer, $listing, $actor, $action, $counter, $note, $isSeller) {
            $locked = MarketplaceListing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $fresh = MarketplaceOffer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->isOpen(), 422, 'Cette offre est déjà clôturée.');

            if ($isSeller) {
                abort_unless($fresh->status === 'pending', 422, "En attente de la réponse de l'acheteur à votre contre-offre.");
                abort_unless(in_array($action, ['accept', 'decline', 'counter'], true), 422, 'Action invalide.');
                if ($action === 'accept') {
                    abort_unless($locked->status === 'active', 422, "L'annonce n'est plus disponible.");
                    $this->settle($locked, $fresh, (float) $fresh->amount, $note);
                    return [$fresh, 'accepted', $locked];
                }
                if ($action === 'decline') {
                    $fresh->update(['status' => 'declined', 'response_message' => $note, 'responded_at' => now()]);
                    return [$fresh, 'declined', $locked];
                }
                abort_unless($locked->status === 'active', 422, "L'annonce n'est plus disponible.");
                abort_if($counter === null || $counter <= 0, 422, 'Indiquez le montant de votre contre-offre.');
                abort_if(abs($counter - (float) $fresh->amount) < 0.01, 422, "La contre-offre doit différer de l'offre.");
                $fresh->update(['status' => 'countered', 'counter_amount' => $counter, 'response_message' => $note, 'responded_at' => now()]);
                return [$fresh, 'countered', $locked];
            }

            // Acheteur
            if ($action === 'withdraw') {
                abort_unless($fresh->status === 'pending', 422, 'Seule une offre en attente peut être retirée.');
                $fresh->update(['status' => 'declined', 'response_message' => 'Offre retirée par l\'acheteur', 'responded_at' => now()]);
                return [$fresh, 'withdrawn', $locked];
            }
            abort_unless($fresh->status === 'countered', 422, 'Aucune contre-offre à traiter.');
            abort_unless(in_array($action, ['accept', 'decline'], true), 422, 'Action invalide.');
            if ($action === 'accept') {
                abort_unless($locked->status === 'active', 422, "L'annonce n'est plus disponible.");
                $this->settle($locked, $fresh, (float) $fresh->counter_amount, $note);
                return [$fresh, 'counter_accepted', $locked];
            }
            $fresh->update(['status' => 'declined', 'response_message' => $note, 'responded_at' => now()]);
            return [$fresh, 'counter_declined', $locked];
        });

        [$final, $event, $lockedListing] = $result;
        $target = $isSeller ? $final->buyer : $listing->seller;
        $target->notify(new MarketplaceOfferUpdated($lockedListing, $final, $actor, $event));
        $this->say($actor, $target, match ($event) {
            'accepted'         => "✅ J'accepte votre offre de {$this->money($final->amount)} pour « {$listing->title} ». L'article vous est réservé.",
            'declined'         => "Je décline votre offre pour « {$listing->title} ».",
            'countered'        => "↔ Contre-offre : {$this->money($final->counter_amount)} pour « {$listing->title} ».",
            'counter_accepted' => "✅ J'accepte votre contre-offre de {$this->money($final->amount)} pour « {$listing->title} ».",
            'counter_declined' => "Je décline votre contre-offre pour « {$listing->title} ».",
            default            => "J'ai retiré mon offre pour « {$listing->title} ».",
        }.($note && in_array($event, ['accepted', 'declined', 'countered', 'counter_accepted', 'counter_declined'], true) ? "\n{$note}" : ''), $listing);

        return $final->fresh();
    }

    /** Offre acceptée : l'annonce passe « réservée » pour cet acheteur et les autres offres sont closes. */
    private function settle(MarketplaceListing $listing, MarketplaceOffer $offer, float $amount, ?string $note): void
    {
        $offer->update(['status' => 'accepted', 'amount' => $amount, 'response_message' => $note, 'responded_at' => now()]);
        $listing->update(['status' => 'reserved', 'sold_to_id' => $offer->buyer_id]);
        $this->closeOpenOffers($listing, $offer->id);
    }

    /** Refuse automatiquement toutes les offres ouvertes (hors celle conservée) et prévient les acheteurs. */
    public function closeOpenOffers(MarketplaceListing $listing, ?int $exceptOfferId = null): void
    {
        $open = MarketplaceOffer::where('listing_id', $listing->id)->whereIn('status', MarketplaceOffer::OPEN)
            ->when($exceptOfferId, fn ($q) => $q->where('id', '!=', $exceptOfferId))->with('buyer')->get();
        foreach ($open as $o) {
            $o->update(['status' => 'declined', 'response_message' => "L'annonce n'est plus disponible", 'responded_at' => now()]);
            $o->buyer?->notify(new MarketplaceOfferUpdated($listing, $o, $listing->seller, 'unavailable'));
        }
    }

    /** Changement d'état par le vendeur : en ligne / réservé / vendu / archivé. */
    public function setStatus(MarketplaceListing $listing, string $status, ?int $buyerId = null): MarketplaceListing
    {
        return DB::transaction(function () use ($listing, $status, $buyerId) {
            $locked = MarketplaceListing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->openOrder(), 422, 'Une vente sécurisée est en cours : terminez-la depuis « Mes commandes » avant de changer l\'état de l\'annonce.');
            switch ($status) {
                case 'active':
                    $locked->update(['status' => 'active', 'sold_at' => null, 'sold_to_id' => null]);
                    break;
                case 'reserved':
                    $locked->update(['status' => 'reserved', 'sold_at' => null, 'sold_to_id' => $buyerId ?? $locked->sold_to_id]);
                    break;
                case 'sold':
                    $locked->update(['status' => 'sold', 'sold_at' => now(), 'sold_to_id' => $buyerId ?? $locked->sold_to_id]);
                    $this->closeOpenOffers($locked);
                    break;
                case 'archived':
                    $locked->update(['status' => 'archived', 'sold_at' => null]);
                    $this->closeOpenOffers($locked);
                    break;
            }
            return $locked;
        });
    }
}
