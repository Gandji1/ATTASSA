<?php

namespace App\Services;

use App\Models\Post;
use App\Models\SystemAnnouncement;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

/**
 * Annonce de la plateforme épinglée en PREMIÈRE PUBLICATION du fil.
 *
 * L'annonce reste la source : elle garde son titre, son texte, sa période et son interrupteur.
 * Quand elle est épinglée, une vraie publication est créée (auteur : l'administrateur qui l'a diffusée,
 * liée par `attachable` à l'annonce). Elle porte les photos et les vidéos, se réagit, se commente et se
 * partage comme n'importe quelle publication — mais le fil la place toujours en tête, et jamais ailleurs,
 * pendant toute la période programmée. Passé la période, la publication existe toujours (lien direct,
 * profil), elle n'occupe simplement plus la tête du fil.
 */
class AnnouncementFeedService
{
    private const CLE_CACHE = 'announcements.pinned_post_id';

    /**
     * Crée ou met à jour la publication du fil de cette annonce, et y attache les fichiers reçus.
     * Renvoie null si l'annonce n'est pas épinglée (elle reste alors un simple bandeau).
     */
    /** Fichiers que le serveur n'a pas pu enregistrer lors du dernier sync() : on les dit à l'administrateur. */
    public array $refuses = [];

    public function sync(SystemAnnouncement $a, array $fichiers = []): ?Post
    {
        $this->refuses = [];
        Cache::forget(self::CLE_CACHE);
        if (! $a->pin_in_feed) return $a->feedPost()->first();   // on ne détruit rien : la publication existante est conservée

        $auteur = User::find($a->created_by);
        if (! $auteur) return null;

        $post = $a->feedPost()->first();
        $texte = trim($a->title."\n\n".$a->content);
        if ($post) {
            $post->update(['content' => $texte]);
        } else {
            $post = Post::create([
                'user_id'         => $auteur->id,
                'type'            => 'text',
                'content'         => $texte,
                'privacy'         => 'public',
                'postable_type'   => User::class,
                'postable_id'     => $auteur->id,
                'attachable_type' => SystemAnnouncement::class,
                'attachable_id'   => $a->id,
                'published_at'    => now(),
            ]);
        }

        $ordre = (int) $post->media()->max('sort_order');
        foreach ($fichiers as $fichier) {
            if (! $fichier instanceof UploadedFile) continue;
            try {
                app(MediaService::class)->attachToPost($post, $fichier, ++$ordre);
            } catch (\Throwable $e) {
                // Un fichier illisible ne doit pas faire perdre l'annonce : on le note et on continue.
                \Illuminate\Support\Facades\Log::warning('Annonce : fichier refusé', [
                    'announcement' => $a->id, 'fichier' => $fichier->getClientOriginalName(), 'erreur' => $e->getMessage(),
                ]);
                $this->refuses[] = $fichier->getClientOriginalName().' : '.$e->getMessage();
            }
        }

        // Le type suit ce que l'annonce porte vraiment : une vidéo joue, une photo s'affiche en grand.
        $types = $post->media()->pluck('type');
        $post->update(['type' => $types->contains('video') ? 'video' : ($types->contains('image') ? 'photo' : ($types->contains('audio') ? 'audio' : 'text'))]);

        return $post->fresh('media');
    }

    /** L'annonce est supprimée : sa publication part avec elle. */
    public function retract(SystemAnnouncement $a): void
    {
        Cache::forget(self::CLE_CACHE);
        $a->feedPost()->get()->each->delete();
    }

    /**
     * La publication épinglée à montrer en tête du fil, ou null.
     * Une seule à la fois : la plus récente des annonces épinglées en cours.
     *
     * Si l'annonce est épinglée mais n'a pas encore de publication (annonce créée avant cette
     * fonction, téléversement interrompu, publication supprimée à la main), elle est créée ici :
     * une annonce épinglée et en cours doit toujours se voir, quoi qu'il se soit passé avant.
     */
    public function pinned(?User $viewer = null): ?Post
    {
        $id = (int) Cache::get(self::CLE_CACHE);
        if (! $id) {
            $id = (int) Post::query()
                ->where('posts.attachable_type', SystemAnnouncement::class)
                ->whereIn('posts.attachable_id', SystemAnnouncement::active()->where('pin_in_feed', true)->select('id'))
                ->orderByDesc('posts.id')->value('posts.id');

            if (! $id) {
                $orpheline = SystemAnnouncement::active()->where('pin_in_feed', true)
                    ->whereNotNull('created_by')->latest('id')->first();
                $id = $orpheline ? (int) optional($this->sync($orpheline))->id : 0;
            }
            // On ne garde en mémoire que les réponses utiles : une absence se revérifie à chaque fois,
            // sinon une annonce tout juste diffusée resterait invisible une minute.
            if ($id) Cache::put(self::CLE_CACHE, $id, 60);
        }
        if (! $id) return null;

        // Celui qui a masqué cette publication ne la revoit pas : une annonce n'est pas une punition.
        if ($viewer && \Illuminate\Support\Facades\DB::table('hidden_posts')->where('user_id', $viewer->id)->where('post_id', $id)->exists()) {
            return null;
        }

        return Post::with('user', 'media', 'postable')->find($id);
    }
}
