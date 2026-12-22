<?php

namespace App\Services;

use App\Models\Comment;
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
                'allow_remix' => $d['allow_remix'] ?? true, 'allow_duet' => $d['allow_duet'] ?? true,
                'allow_stitch' => $d['allow_stitch'] ?? true, 'allow_sound' => $d['allow_sound'] ?? true,
            ]);
            return $reel;
        });

        if ($replyTo) {
            // Réponse par vidéo : l'auteur du commentaire est prévenu, puis l'auteur du reel s'il est quelqu'un d'autre
            $owner = $replyTo->user;
            if ($owner && $owner->id !== $me->id) $owner->notify(new ReelRemixed($reel, $me, $owner->id));
            if ($original?->user && $original->user_id !== $me->id && $original->user_id !== $owner?->id) $original->user->notify(new ReelRemixed($reel, $me, $owner?->id));
        } elseif ($original && $original->user_id !== $me->id && $original->user) {
            $original->user->notify(new ReelRemixed($reel, $me));
        }
        return $reel;
    }

    /**
     * Le commentaire auquel on veut répondre par une vidéo, avec le reel qui le porte. Refuse (404/403/422) si le reel ou le commentaire
     * n'est pas visible par le membre, si les commentaires sont fermés pour lui, ou si le commentaire a été supprimé.
     * @return array{0:Comment,1:Reel}
     */
    public function replyTarget(User $me, int $commentId): array
    {
        $comment = Comment::with(['user', 'post'])->find($commentId);
        abort_unless($comment && $comment->post, 422, 'Ce commentaire n\'existe plus.');
        $reel = Reel::visibleTo($me)->where('post_id', $comment->post_id)->with('user')->first();
        abort_unless($reel, 422, 'Ce commentaire n\'est pas sur un reel que vous pouvez voir.');
        abort_unless($me->can('comment', $comment->post), 403, 'Les commentaires sont fermés : impossible de répondre par une vidéo.');
        abort_if(Comment::visibleTo($me, $comment->post)->whereKey($comment->id)->doesntExist(), 422, 'Ce commentaire n\'est pas disponible.');
        return [$comment, $reel];
    }
}
