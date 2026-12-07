<?php

declare(strict_types=1);

namespace App\Support\Deletion;

use App\Support\Files\MediaDisk;
use App\Support\Files\PrivateUploads;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Archivos que quedan huérfanos al eliminar filas (plan 037, DA-4). Se acumulan mientras corre la transacción y se
 * borran del disco DESPUÉS de confirmarla: si la base se revierte, los archivos siguen en su sitio. Un archivo que ya
 * no existe cuenta como borrado; un fallo del disco no deshace el borrado de la base: se reporta (sin datos
 * personales) para limpiarlo a mano.
 */
final class ErasedFiles
{
    /** @var list<string> rutas del disco privado de propuestas */
    private array $private = [];

    /** @var list<string> rutas del disco `media` */
    private array $media = [];

    /** @var list<string> carpetas del disco privado */
    private array $privateDirectories = [];

    /** @var list<string> carpetas del disco `media` */
    private array $mediaDirectories = [];

    /** @param  iterable<mixed>  $paths */
    public function addPrivate(iterable $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                $this->private[] = $path;
            }
        }
    }

    /** @param  iterable<mixed>  $paths */
    public function addMedia(iterable $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                $this->media[] = $path;
            }
        }
    }

    public function addPrivateDirectory(string $directory): void
    {
        $this->privateDirectories[] = $directory;
    }

    public function addMediaDirectory(string $directory): void
    {
        $this->mediaDirectories[] = $directory;
    }

    public function merge(self $other): void
    {
        $this->private = [...$this->private, ...$other->private];
        $this->media = [...$this->media, ...$other->media];
        $this->privateDirectories = [...$this->privateDirectories, ...$other->privateDirectories];
        $this->mediaDirectories = [...$this->mediaDirectories, ...$other->mediaDirectories];
    }

    /** @return int cuántos archivos y carpetas se pidió borrar */
    public function count(): int
    {
        return count($this->private) + count($this->media) + count($this->privateDirectories) + count($this->mediaDirectories);
    }

    /** Borra todo lo acumulado; devuelve cuántas operaciones fallaron (ya reportadas). */
    public function sweep(): int
    {
        $failures = 0;
        $private = app(PrivateUploads::class)->disk();
        $media = MediaDisk::get();

        foreach (array_unique($this->private) as $path) {
            $failures += $this->attempt(static fn () => $private->delete($path));
        }

        foreach (array_unique($this->media) as $path) {
            $failures += $this->attempt(static fn () => $media->delete($path));
        }

        foreach (array_unique($this->privateDirectories) as $directory) {
            $failures += $this->attempt(static fn () => $private->deleteDirectory($directory));
        }

        foreach (array_unique($this->mediaDirectories) as $directory) {
            $failures += $this->attempt(static fn () => $media->deleteDirectory($directory));
        }

        return $failures;
    }

    /** @param  callable(): mixed  $operation */
    private function attempt(callable $operation): int
    {
        try {
            $operation();

            return 0;
        } catch (Throwable $exception) {
            // Sin rutas ni nombres en el registro: solo el tipo de fallo; la ruta puede llevar identificadores.
            Log::warning('No se pudo borrar un archivo al eliminar contenido.', ['exception' => $exception::class]);

            return 1;
        }
    }
}
