<?php

namespace App\Services;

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
    public function publish(User $me, array $d, UploadedFile $video, ?UploadedFile $thumbnail = null, ?Reel $original = null, ?string $type = null, ?Sound $sound = null): Reel
    {
        $reel = DB::transaction(function () use ($me, $d, $video, $thumbnail, $original, $type, $sound) {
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
                'original_reel_id' => $original?->id, 'remix_type' => $type, 'sound_id' => $sound?->id,
                'allow_remix' => $d['allow_remix'] ?? true, 'allow_duet' => $d['allow_duet'] ?? true,
                'allow_stitch' => $d['allow_stitch'] ?? true, 'allow_sound' => $d['allow_sound'] ?? true,
            ]);
            return $reel;
        });

        if ($original && $original->user_id !== $me->id && $original->user) $original->user->notify(new ReelRemixed($reel, $me));
        return $reel;
    }
}
