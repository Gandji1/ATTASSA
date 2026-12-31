<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use League\Flysystem\Visibility;
use Throwable;

/**
 * Un seul disque pour l'application, deux endroits derrière : le volume du serveur et le stockage en ligne (Neon).
 *
 * Chaque fichier reste là où il a été écrit : on le lit sur le serveur s'il y est, sinon en ligne. Si l'endroit prévu
 * pour écrire refuse (quota dépassé, disque presque plein), l'autre prend le relais.
 */
class DisqueHybride implements FilesystemAdapter
{
    private LocalFilesystemAdapter $serveur;

    public function __construct(
        private string $racine,
        private string $distantNom,
        private bool $serveurDabord,
        private int $placeMinimale,
    ) {
        $this->serveur = new LocalFilesystemAdapter(
            $racine,
            PortableVisibilityConverter::fromArray([], Visibility::PUBLIC),
            lazyRootCreation: true,
        );
    }

    private function distant(): FilesystemAdapter
    {
        return Storage::disk($this->distantNom)->getAdapter();
    }

    public function surServeur(string $path): bool
    {
        return $this->serveur->fileExists($path);
    }

    /** Copie sur le serveur un fichier resté en ligne : les demandes suivantes se font sur place. */
    public function rapatrier(string $path): bool
    {
        if ($this->surServeur($path)) return true;
        if (! $this->serveurDisponible()) return false;
        try {
            $this->serveur->write($path, $this->distant()->read($path), new Config(['visibility' => Visibility::PUBLIC]));

            return true;
        } catch (Throwable $e) {
            try { $this->serveur->delete($path); } catch (Throwable) {}     // pas de fichier à moitié écrit
            Log::warning('Rapatriement impossible : '.mb_substr($e->getMessage(), 0, 200));

            return false;
        }
    }

    private function ou(string $path): FilesystemAdapter
    {
        return $this->surServeur($path) ? $this->serveur : $this->distant();
    }

    private function serveurDisponible(): bool
    {
        if (! Volume::monte($this->racine)) return false;
        $libre = @disk_free_space($this->racine);

        return $libre === false || $libre > $this->placeMinimale;
    }

    public function getUrl(string $path): string
    {
        return $this->surServeur($path) ? asset('storage/'.$path) : Storage::disk($this->distantNom)->url($path);
    }

    // ── Écritures ────────────────────────────────────────────────────────────────────────────

    private function ecrire(string $path, Closure $operation): void
    {
        $ordre = ! $this->serveurDisponible() ? ['distant'] : ($this->serveurDabord ? ['serveur', 'distant'] : ['distant', 'serveur']);

        foreach ($ordre as $rang => $lieu) {
            try {
                $operation($lieu === 'serveur' ? $this->serveur : $this->distant());
                // Une ancienne copie sur le serveur masquerait le fichier neuf écrit en ligne
                if ($lieu === 'distant' && $this->surServeur($path)) $this->serveur->delete($path);

                return;
            } catch (Throwable $e) {
                if ($lieu === 'serveur') {
                    try { $this->serveur->delete($path); } catch (Throwable) {}     // pas de fichier à moitié écrit
                }
                if ($rang === count($ordre) - 1) throw $e;
                Log::warning("Stockage « {$lieu} » indisponible, fichier écrit ailleurs : ".mb_substr($e->getMessage(), 0, 200));
            }
        }
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->ecrire($path, fn (FilesystemAdapter $d) => $d->write($path, $contents, $config));
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        // Copie de travail : l'envoi en ligne peut fermer le flux reçu, il faut pouvoir le relire pour le second essai
        $copie = tmpfile();
        stream_copy_to_stream($contents, $copie);
        $chemin = stream_get_meta_data($copie)['uri'];

        try {
            $this->ecrire($path, function (FilesystemAdapter $d) use ($path, $chemin, $config) {
                $flux = fopen($chemin, 'rb');
                try {
                    $d->writeStream($path, $flux, $config);
                } finally {
                    if (is_resource($flux)) fclose($flux);
                }
            });
        } finally {
            fclose($copie);
        }
    }

    public function delete(string $path): void
    {
        if ($this->surServeur($path)) {
            $this->serveur->delete($path);
            try { $this->distant()->delete($path); } catch (Throwable) {}

            return;
        }
        $this->distant()->delete($path);
    }

    public function deleteDirectory(string $path): void
    {
        $this->serveur->deleteDirectory($path);
        $this->distant()->deleteDirectory($path);
    }

    public function createDirectory(string $path, Config $config): void
    {
        ($this->serveurDisponible() ? $this->serveur : $this->distant())->createDirectory($path, $config);
    }

    public function setVisibility(string $path, string $visibility): void
    {
        $this->ou($path)->setVisibility($path, $visibility);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        if ($this->surServeur($source)) {
            $this->serveur->copy($source, $destination, $config);

            return;
        }
        $flux = $this->distant()->readStream($source);
        $this->writeStream($destination, $flux, $config);
        if (is_resource($flux)) fclose($flux);
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->copy($source, $destination, $config);
        $this->delete($source);
    }

    // ── Lectures ─────────────────────────────────────────────────────────────────────────────

    public function fileExists(string $path): bool
    {
        return $this->surServeur($path) || $this->distant()->fileExists($path);
    }

    public function directoryExists(string $path): bool
    {
        return $this->serveur->directoryExists($path) || $this->distant()->directoryExists($path);
    }

    public function read(string $path): string { return $this->ou($path)->read($path); }

    public function readStream(string $path) { return $this->ou($path)->readStream($path); }

    public function visibility(string $path): FileAttributes { return $this->ou($path)->visibility($path); }

    public function mimeType(string $path): FileAttributes { return $this->ou($path)->mimeType($path); }

    public function lastModified(string $path): FileAttributes { return $this->ou($path)->lastModified($path); }

    public function fileSize(string $path): FileAttributes { return $this->ou($path)->fileSize($path); }

    public function listContents(string $path, bool $deep): iterable
    {
        $vus = [];
        foreach ($this->serveur->listContents($path, $deep) as $element) {
            $vus[$element->path()] = true;
            yield $element;
        }
        foreach ($this->distant()->listContents($path, $deep) as $element) {
            if (! isset($vus[$element->path()])) yield $element;
        }
    }
}
