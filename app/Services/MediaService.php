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
        $path = $file->store("posts/{$type}s/".date('Y/m'), media_disk());
        return $post->media()->create([
            'type'          => $type,
            'path'          => $path,
            'original_name' => $file->getClientOriginalName(),
            'size'          => $file->getSize(),
            'mime_type'     => $mime,
            'sort_order'    => $order,
        ]);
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
