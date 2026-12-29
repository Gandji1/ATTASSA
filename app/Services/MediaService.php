<?php
namespace App\Services;
use App\Models\Post;
use App\Models\PostMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class MediaService
{
    /** Extensions audio acceptées (le type MIME détecté est parfois « video/* » pour un fichier audio : m4a, wma, webm…). */
    public const AUDIO_EXT = ['mp3','wav','wave','m4a','aac','ogg','oga','opus','flac','weba','wma','amr','aif','aiff','mid','midi','3gp','mka','ac3','caf'];
    private const OTHER_MIMES = ['image/jpeg','image/png','image/gif','image/webp','application/pdf'];

    /** Limites réglées par l'administration (Paramètres → Médias) : taille image / vidéo-audio-PDF en Mo, fichiers par publication. */
    public static function limits(): array
    {
        $clamp = fn ($v, $min, $max, $def) => max($min, min($max, (int) ($v ?: $def)));
        return [
            'image' => $clamp(\App\Models\Setting::get('max_image_size_mb'), 1, 50, 10),
            'video' => $clamp(\App\Models\Setting::get('max_video_size_mb'), 5, 1000, 1000),
            'files' => $clamp(\App\Models\Setting::get('max_files_per_post'), 1, 20, 10),
        ];
    }

    public static function isAudio(UploadedFile $file): bool
    {
        $mime = (string) $file->getMimeType();
        $ext = strtolower($file->getClientOriginalExtension());
        return str_starts_with($mime, 'audio/') || in_array($ext, self::AUDIO_EXT, true)
            || ($mime === 'application/ogg' || $mime === 'application/x-flac');
    }

    /** Photo, vidéo, audio (tous formats) ou PDF. */
    public static function isAccepted(UploadedFile $file): bool
    {
        $mime = (string) $file->getMimeType();
        return self::isAudio($file) || str_starts_with($mime, 'video/') || in_array($mime, self::OTHER_MIMES, true);
    }

    public function attachToPost(Post $post, UploadedFile $file, int $order = 0, ?UploadedFile $cover = null, ?array $trim = null, ?string $quality = null): PostMedia
    {
        $mime = $file->getMimeType();
        $type = self::isAudio($file) ? 'audio' : $this->detectType($mime);
        $dir = "posts/{$type}s/".date('Y/m');
        // Image : redressée, réduite, sans métadonnées, avec miniature. Autres fichiers : enregistrés tels quels.
        $saved = $type === 'image'
            ? app(ImageProcessor::class)->store($file, $dir, 'post', thumbnail: true)
            : ['path' => $file->store($dir, media_disk()), 'thumbnail' => null, 'width' => null, 'height' => null, 'size' => $file->getSize()];
        // Audio : pochette facultative (image redimensionnée), servie comme « miniature » de la publication
        if ($type === 'audio' && $cover) {
            $c = app(ImageProcessor::class)->store($cover, 'posts/covers/'.date('Y/m'), 'post');
            $saved['thumbnail'] = $c['path'];
        }
        $media = $post->media()->create([
            'type'          => $type,
            'path'          => $saved['path'],
            'thumbnail'     => $saved['thumbnail'],
            'width'         => $saved['width'],
            'height'        => $saved['height'],
            'original_name' => $file->getClientOriginalName(),
            'size'          => $saved['size'],
            'mime_type'     => $mime,
            'sort_order'    => $order,
            'trim_start'    => $type === 'video' && $trim ? round($trim[0], 2) : null,
            'trim_end'      => $type === 'video' && $trim ? round($trim[1], 2) : null,
        ] + ($type === 'video' && $quality && $quality !== 'standard' ? ['quality' => $quality] : []));
        // Vidéo : conversion et aperçu en tâche de fond (file « media »), une fois la publication enregistrée
        if ($type === 'video') \App\Jobs\ProcessPostVideoJob::dispatch($media)->afterCommit();
        return $media;
    }

    public function deleteMedia(PostMedia $media): void
    {
        Storage::disk(media_disk())->delete($media->path);
        if ($media->thumbnail) Storage::disk(media_disk())->delete($media->thumbnail);
        \App\Support\Origines::effacer([$media->path_origine]);
        $media->delete();
    }

    private function detectType(string $mime): string
    {
        if (str_starts_with($mime, 'image'))       return 'image';
        if (str_starts_with($mime, 'video'))       return 'video';
        if (str_starts_with($mime, 'audio'))       return 'audio';
        if ($mime === 'application/pdf')            return 'document';
        return 'document';
    }
}
