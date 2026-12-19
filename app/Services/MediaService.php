<?php
namespace App\Services;
use App\Models\Post;
use App\Models\PostMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class MediaService
{
    public function attachToPost(Post $post, UploadedFile $file, int $order = 0): PostMedia
    {
        $mime = $file->getMimeType();
        $type = $this->detectType($mime);
        $dir = "posts/{$type}s/".date('Y/m');
        // Image : redressée, réduite, sans métadonnées, avec miniature. Autres fichiers : enregistrés tels quels.
        $saved = $type === 'image'
            ? app(ImageProcessor::class)->store($file, $dir, 'post', thumbnail: true)
            : ['path' => $file->store($dir, media_disk()), 'thumbnail' => null, 'width' => null, 'height' => null, 'size' => $file->getSize()];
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
        ]);
        // Vidéo : conversion et aperçu en tâche de fond (file « media »), une fois la publication enregistrée
        if ($type === 'video') \App\Jobs\ProcessPostVideoJob::dispatch($media)->afterCommit();
        return $media;
    }

    public function deleteMedia(PostMedia $media): void
    {
        Storage::disk(media_disk())->delete($media->path);
        if ($media->thumbnail) Storage::disk(media_disk())->delete($media->thumbnail);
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
