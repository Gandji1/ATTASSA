<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Point d'entrée unique pour enregistrer une image envoyée par un membre.
 *
 * JPEG, PNG et WebP sont décodés puis ré-encodés : image redressée selon son orientation EXIF, réduite à la taille utile
 * (jamais agrandie) et SANS métadonnées (la position GPS d'une photo ne doit pas fuiter). Une miniature peut être produite.
 * Les GIF (souvent animés) et tout fichier qui n'est pas une image sont enregistrés tels quels.
 */
class ImageProcessor
{
    private const PROCESSABLE = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = new ImageManager(new Driver());
    }

    /** Le fichier sera-t-il retraité (et pas seulement copié) ? */
    public function canProcess(UploadedFile $file): bool
    {
        return isset(self::PROCESSABLE[(string) $file->getMimeType()]);
    }

    /**
     * Enregistre le fichier dans $dir du disque média et renvoie ses informations :
     * path, thumbnail (ou null), width, height (null si non traité), size, mime.
     *
     * @param  string  $kind       clé de config('media.max_side') : post, avatar, cover, listing, story, message, ad, event
     * @param  bool    $thumbnail  produire aussi une miniature (WebP, côté max config('media.max_side.thumb'))
     */
    public function store(UploadedFile $file, string $dir, string $kind = 'post', bool $thumbnail = false): array
    {
        $disk = Storage::disk(media_disk());
        $mime = (string) $file->getMimeType();

        if (! $this->canProcess($file)) {
            return ['path' => $file->store($dir, media_disk()), 'thumbnail' => null, 'width' => null, 'height' => null, 'size' => $file->getSize(), 'mime' => $mime];
        }

        $real = $file->getRealPath();
        $dims = @getimagesize($real);
        if (! $dims) $this->refuse("Ce fichier n'est pas une image valide.");
        if ($dims[0] * $dims[1] > (int) config('media.max_pixels')) {
            $this->refuse('Cette image est trop grande (plus de '.(int) (config('media.max_pixels') / 1_000_000).' mégapixels). Réduisez-la avant de l\'envoyer.');
        }

        try {
            $image = $this->manager->read($real);     // l'orientation EXIF est appliquée à la lecture
            $side  = (int) config('media.max_side.'.$kind, config('media.max_side.post'));
            $image->scaleDown($side, $side);

            $ext     = self::PROCESSABLE[$mime];
            $encoded = $image->encode($this->encoder($ext));
            $name    = Str::random(40);
            $path    = trim($dir, '/').'/'.$name.'.'.$ext;
            $disk->put($path, (string) $encoded);
            $result  = ['path' => $path, 'thumbnail' => null, 'width' => $image->width(), 'height' => $image->height(), 'size' => $encoded->size(), 'mime' => $mime];

            if ($thumbnail) {
                $t = (int) config('media.max_side.thumb');
                if ($image->width() > $t || $image->height() > $t) {
                    $image->scaleDown($t, $t);
                    $tpath = trim($dir, '/').'/thumbs/'.$name.'.webp';
                    $disk->put($tpath, (string) $image->encode(new WebpEncoder(quality: 80)));
                    $result['thumbnail'] = $tpath;
                }
            }
            return $result;
        } catch (ValidationException | \League\Flysystem\FilesystemException $e) {
            throw $e;   // le stockage qui refuse n'a rien à voir avec l'image : ne pas la dire « corrompue »
        } catch (Throwable $e) {
            report($e);
            $this->refuse("Cette image n'a pas pu être traitée : elle est peut-être corrompue.");
        }
    }

    /** Raccourci : enregistre et ne renvoie que le chemin. */
    public function storePath(UploadedFile $file, string $dir, string $kind = 'post'): string
    {
        return $this->store($file, $dir, $kind)['path'];
    }

    private function encoder(string $ext)
    {
        $q = (int) config('media.quality');
        return match ($ext) {
            'png'   => new PngEncoder(),
            'webp'  => new WebpEncoder(quality: $q),
            default => new JpegEncoder(quality: $q, progressive: true),
        };
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
