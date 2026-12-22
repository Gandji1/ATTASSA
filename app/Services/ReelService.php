<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Reel;
use App\Models\Sound;
use App\Models\User;
use App\Notifications\ReelRemixed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Naissance d'un reel : publication + média + reel (+ lien vers l'original et le son), et prévenir l'auteur d'origine. */
class ReelService
{
    public function __construct(private PostService $posts) {}

    /**
     * @param array{content?:?string,privacy?:?string,allow_download?:bool,trim_start?:mixed,trim_end?:mixed,duration:int,audio_name?:?string,audio_artist?:?string,
     *              allow_remix?:bool,allow_duet?:bool,allow_stitch?:bool,allow_sound?:bool} $d
     */
    public function publish(User $me, array $d, UploadedFile $video, ?UploadedFile $thumbnail = null, ?Reel $original = null, ?string $type = null, ?Sound $sound = null, ?Comment $replyTo = null): Reel
    {
        $reel = DB::transaction(function () use ($me, $d, $video, $thumbnail, $original, $type, $sound, $replyTo) {
            $post = $this->posts->create($me, [
                'content' => $d['content'] ?? null,
                'privacy' => $d['privacy'] ?? 'public',
                'allow_download' => $d['allow_download'] ?? true,
                'trim_start' => $d['trim_start'] ?? null, 'trim_end' => $d['trim_end'] ?? null,
            ], [$video]);
            $post->update(['type' => 'reel']);

            $thumb = $thumbnail ? app(ImageProcessor::class)->storePath($thumbnail, 'reels/thumbs/'.date('Y/m'), 'thumb') : null;
            $media = $post->media->first();
            $media?->update(['duration' => $d['duration'], 'thumbnail' => $thumb]);

            $reel = Reel::create([
                'user_id' => $me->id, 'post_id' => $post->id, 'video_path' => $media->path, 'thumbnail' => $thumb,
                'duration' => $d['duration'], 'audio_name' => $d['audio_name'] ?? null, 'audio_artist' => $d['audio_artist'] ?? null,
                'original_reel_id' => $original?->id, 'remix_type' => $type, 'sound_id' => $sound?->id, 'reply_comment_id' => $replyTo?->id,
                'reply_quote_name' => $replyTo?->user?->full_name ? mb_substr($replyTo->user->full_name, 0, 120) : null,
                'reply_quote_text' => $replyTo ? mb_substr(trim((string) $replyTo->content) ?: 'GIF', 0, 300) : null,
                'allow_remix' => $d['allow_remix'] ?? true, 'allow_duet' => $d['allow_duet'] ?? true,
                'allow_stitch' => $d['allow_stitch'] ?? true, 'allow_sound' => $d['allow_sound'] ?? true,
            ]);
            return $reel;
        });

        if ($replyTo) {
            // Réponse par vidéo : l'auteur du commentaire est prévenu, puis l'auteur de la publication s'il est quelqu'un d'autre
            $owner = $replyTo->user;
            $postOwner = $replyTo->post?->user;
            if ($owner && $owner->id !== $me->id) $owner->notify(new ReelRemixed($reel, $me, $owner->id));
            if ($postOwner && $postOwner->id !== $me->id && $postOwner->id !== $owner?->id) $postOwner->notify(new ReelRemixed($reel, $me, $owner?->id));
        } elseif ($original && $original->user_id !== $me->id && $original->user) {
            $original->user->notify(new ReelRemixed($reel, $me));
        }
        return $reel;
    }

    /**
     * Fiche « reel » d'une vidéo de publication ordinaire (fil, Watch…), créée à la demande : elle sert d'original pour un duo, un collage
     * ou « utiliser ce son », exactement comme un reel. Le son de la vidéo est extrait tout de suite. Les autres membres ne peuvent créer
     * à partir d'une vidéo que si son auteur autorise le téléchargement (même règle que pour enregistrer la vidéo).
     */
    public function adopt(Post $post): Reel
    {
        abort_if($post->shared_post_id, 404);
        if ($reel = Reel::where('post_id', $post->id)->first()) {
            // Le réglage de l'auteur (téléchargement autorisé ou non) est relu à chaque fois
            if ($reel->from_post && $reel->allow_remix !== (bool) $post->allow_download) $reel->forceFill(['allow_remix' => (bool) $post->allow_download])->save();
            return $reel;
        }
        abort_if($post->type === 'reel', 404);
        $media = $post->media()->where('type', 'video')->orderBy('id')->first();
        abort_unless($media, 404, 'Cette publication ne contient pas de vidéo.');
        $ok = (bool) $post->allow_download;
        $reel = Reel::create([
            'user_id' => $post->user_id, 'post_id' => $post->id, 'video_path' => $media->path, 'thumbnail' => $media->thumbnail,
            'duration' => (int) ($media->duration ?: 1), 'allow_remix' => $ok, 'allow_duet' => true, 'allow_stitch' => true, 'allow_sound' => true, 'from_post' => true,
        ]);
        try { \App\Jobs\ExtractReelSoundJob::dispatchSync($reel->id); } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning('Son de la vidéo non extrait', ['reel' => $reel->id, 'erreur' => $e->getMessage()]); }
        return $reel->fresh();
    }

    /**
     * Le commentaire auquel on veut répondre par une vidéo, et sa publication. Refuse (422/403) si la publication n'est pas visible par le membre,
     * si les commentaires sont fermés pour lui, si le commentaire a été supprimé ou si son auteur refuse les réponses par vidéo.
     * Sur un reel, le reel est renvoyé (il devient l'original du lien) ; sur toute autre publication, null.
     * @return array{0:Comment,1:?Reel}
     */
    public function replyTarget(User $me, int $commentId): array
    {
        $comment = Comment::with(['user', 'post.user'])->find($commentId);
        abort_unless($comment && $comment->post, 422, 'Ce commentaire n\'existe plus.');
        $post = $comment->post;
        $reel = null;
        if ($post->type === 'reel') {
            $reel = Reel::visibleTo($me)->where('post_id', $post->id)->with('user')->first();
            abort_unless($reel, 422, 'Ce commentaire n\'est pas sur une publication que vous pouvez voir.');
        } else {
            abort_unless($me->can('view', $post), 422, 'Ce commentaire n\'est pas sur une publication que vous pouvez voir.');
        }
        abort_unless($me->can('comment', $post), 403, 'Les commentaires sont fermés : impossible de répondre par une vidéo.');
        abort_if(Comment::visibleTo($me, $post)->whereKey($comment->id)->doesntExist(), 422, 'Ce commentaire n\'est pas disponible.');
        abort_if($comment->user && $comment->user_id !== $me->id && ! $comment->user->reel_allow_video_reply, 403, 'Cette personne n\'autorise pas les réponses par vidéo à ses commentaires.');
        return [$comment, $reel];
    }
}
