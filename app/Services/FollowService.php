<?php

namespace App\Services;

use App\Models\Follow;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Les abonnés, mécanisme unique du réseau.
 *
 * S'abonner à quelqu'un lui ajoute un abonné, tout de suite, sans demande ni acceptation.
 * Quand les deux personnes sont abonnées l'une à l'autre, elles sont amies : la ligne dans
 * `friendships` est créée toute seule, pour que tout ce qui dépend des amis (confidentialité
 * « Amis », listes d'amis, messagerie, anniversaires…) continue de fonctionner sans changement.
 * Se désabonner rompt l'amitié mais laisse l'autre abonné s'il l'était.
 */
class FollowService
{
    /** S'abonner. Retourne l'état complet de la relation. */
    public function follow(User $moi, User $cible): array
    {
        abort_if($moi->id === $cible->id, 422, 'Vous ne pouvez pas vous abonner à vous-même.');
        abort_if($moi->isBlockedWith($cible), 403, 'Action impossible.');
        abort_if(! $cible->is_active, 404);

        $nouveau = false;
        $amis    = false;

        DB::transaction(function () use ($moi, $cible, &$nouveau, &$amis) {
            $suivi = Follow::firstOrCreate(['follower_id' => $moi->id, 'following_id' => $cible->id]);
            $nouveau = $suivi->wasRecentlyCreated;

            if ($nouveau) {
                DB::table('users')->where('id', $cible->id)->increment('followers_count');
                DB::table('users')->where('id', $moi->id)->increment('following_count');
            }

            // Abonnement réciproque : les deux deviennent amis
            if ($this->suit($cible, $moi)) {
                $amis = $this->nouerAmitie($moi, $cible);
            }
        });

        if ($nouveau) {
            $cible->notify(new \App\Notifications\NewFollower($moi, $amis));
        }

        return $this->etat($moi->fresh(), $cible->fresh());
    }

    /** Se désabonner : l'amitié tombe aussi, puisqu'elle n'est plus réciproque. */
    public function unfollow(User $moi, User $cible): array
    {
        DB::transaction(function () use ($moi, $cible) {
            $supprime = Follow::where(['follower_id' => $moi->id, 'following_id' => $cible->id])->delete();
            if ($supprime) {
                DB::table('users')->where('id', $cible->id)->where('followers_count', '>', 0)->decrement('followers_count');
                DB::table('users')->where('id', $moi->id)->where('following_count', '>', 0)->decrement('following_count');
            }
            $this->romprAmitie($moi->id, $cible->id);
        });

        return $this->etat($moi->fresh(), $cible->fresh());
    }

    /** Coupe la relation dans les deux sens (blocage, suppression de compte). */
    public function separer(int $a, int $b): void
    {
        DB::transaction(function () use ($a, $b) {
            foreach ([[$a, $b], [$b, $a]] as [$de, $vers]) {
                if (Follow::where(['follower_id' => $de, 'following_id' => $vers])->delete()) {
                    DB::table('users')->where('id', $vers)->where('followers_count', '>', 0)->decrement('followers_count');
                    DB::table('users')->where('id', $de)->where('following_count', '>', 0)->decrement('following_count');
                }
            }
            $this->romprAmitie($a, $b);
        });
    }

    /** Qui s'est abonné à moi sans que je le suive en retour : les gens à suivre en retour. */
    public function aSuivreEnRetour(User $moi, int $limite = 50)
    {
        return User::query()->where('is_active', true)
            ->whereIn('users.id', fn ($s) => $s->select('follower_id')->from('follows')->where('following_id', $moi->id))
            ->whereNotIn('users.id', fn ($s) => $s->select('following_id')->from('follows')->where('follower_id', $moi->id))
            ->orderByDesc('users.followers_count')->limit($limite)->get();
    }

    /** Les identifiants, parmi ceux donnés, auxquels je suis abonné : évite une requête par carte. */
    public function suivisParmi(?User $moi, iterable $ids): \Illuminate\Support\Collection
    {
        $ids = collect($ids)->filter()->values();
        if (! $moi || $ids->isEmpty()) {
            return collect();
        }
        return DB::table('follows')->where('follower_id', $moi->id)
            ->whereIn('following_id', $ids)->pluck('following_id');
    }

    public function etat(User $moi, User $cible): array
    {
        $jeSuis   = $this->suit($moi, $cible);
        $ilMeSuit = $this->suit($cible, $moi);
        // Amis = abonnement réciproque ET amitié réellement nouée (le réglage « qui peut
        // devenir mon ami » peut s'y opposer même quand les deux se suivent).
        $amis = $jeSuis && $ilMeSuit && Friendship::where('status', 'accepted')
            ->where(fn ($q) => $q->where('sender_id', $moi->id)->where('receiver_id', $cible->id))
            ->orWhere(fn ($q) => $q->where('status', 'accepted')->where('sender_id', $cible->id)->where('receiver_id', $moi->id))
            ->exists();

        return [
            'following'       => $jeSuis,
            'follows_me'      => $ilMeSuit,
            'friends'         => $amis,
            'followers_count' => (int) $cible->followers_count,
            'following_count' => (int) $cible->following_count,
        ];
    }

    private function suit(User $a, User $b): bool
    {
        return Follow::where(['follower_id' => $a->id, 'following_id' => $b->id])->exists();
    }

    /**
     * Crée l'amitié dérivée de l'abonnement mutuel. Le réglage « qui peut m'ajouter » reste
     * respecté : il décide maintenant qui peut devenir mon ami, pas qui peut s'abonner.
     */
    private function nouerAmitie(User $a, User $b): bool
    {
        foreach ([[$a, $b], [$b, $a]] as [$un, $autre]) {
            if ($autre->who_can_add_friends === 'friends_of_friends' && ! $un->hasMutualFriendWith($autre)) {
                return false;
            }
        }

        $existante = Friendship::where(fn ($q) => $q->where('sender_id', $a->id)->where('receiver_id', $b->id))
            ->orWhere(fn ($q) => $q->where('sender_id', $b->id)->where('receiver_id', $a->id))->first();

        if ($existante) {
            if ($existante->status !== 'accepted') {
                $existante->update(['status' => 'accepted', 'accepted_at' => now()]);
            }
            return true;
        }

        Friendship::create([
            'sender_id' => $a->id, 'receiver_id' => $b->id,
            'status' => 'accepted', 'accepted_at' => now(),
        ]);
        return true;
    }

    /** Retire l'amitié et l'appartenance aux listes d'amis des deux côtés. */
    private function romprAmitie(int $a, int $b): void
    {
        Friendship::where(fn ($q) => $q->where('sender_id', $a)->where('receiver_id', $b))
            ->orWhere(fn ($q) => $q->where('sender_id', $b)->where('receiver_id', $a))->delete();

        foreach ([[$a, $b], [$b, $a]] as [$proprietaire, $membre]) {
            \App\Models\FriendListMember::where('user_id', $membre)
                ->whereIn('friend_list_id', \App\Models\FriendList::where('user_id', $proprietaire)->select('id'))->delete();
        }
    }

    /** Recalcule les compteurs de quelques personnes (après une suppression de compte par exemple). */
    public function recalculer(array $ids): void
    {
        foreach (array_unique($ids) as $id) {
            DB::table('users')->where('id', $id)->update([
                'followers_count' => DB::table('follows')->where('following_id', $id)->count(),
                'following_count' => DB::table('follows')->where('follower_id', $id)->count(),
            ]);
        }
    }
}
