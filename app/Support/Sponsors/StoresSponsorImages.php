<?php

declare(strict_types=1);

namespace App\Support\Sponsors;

use App\Actions\Program\DeleteProgramImage;
use App\Actions\Program\StoreProgramImage;
use App\Enums\ProgramImageType;
use App\Models\Event;
use App\Models\Sponsor;
use App\Models\SponsorImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Galería de un patrocinador para `CreateSponsor`, `UpdateSponsor` y `DeleteSponsor` (plan 040, F1):
 * hasta `MAX_IMAGES` imágenes por patrocinador, cada una JPG, PNG o WebP de hasta 2 MB, guardadas en el disco `media`
 * por su contenido. Las filas nuevas se ordenan al final; quitar una no reordena las demás.
 */
trait StoresSponsorImages
{
    /**
     * @param  array<string, mixed>  $data
     * @return list<UploadedFile> los archivos subidos que trae `$data['images']`, en su orden
     */
    private function uploadedImages(array $data): array
    {
        $images = $data['images'] ?? [];

        return array_values(array_filter(
            is_array($images) ? $images : [$images],
            static fn (mixed $file): bool => $file instanceof UploadedFile,
        ));
    }

    /**
     * Rechaza antes de tocar el disco si la galería quedaría con más de `MAX_IMAGES` imágenes.
     *
     * @throws ValidationException
     */
    private function assertWithinLimit(int $kept, int $added): void
    {
        if ($kept + $added > SponsorRules::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => __('sponsors.images.too_many', ['max' => SponsorRules::MAX_IMAGES]),
            ]);
        }
    }

    /**
     * Guarda cada archivo y crea su fila al final de la galería. Anota cada ruta guardada en `$stored` para que,
     * si algo falla después, quien llama borre los archivos huérfanos.
     *
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $stored  (por referencia) rutas ya guardadas
     *
     * @throws ValidationException
     */
    private function attachImages(Sponsor $sponsor, Event $event, array $files, array &$stored): void
    {
        $position = (int) SponsorImage::query()->where('sponsor_id', $sponsor->id)->max('position');

        foreach ($files as $file) {
            try {
                $path = app(StoreProgramImage::class)->handle($file, $event, ProgramImageType::SponsorImage);
            } catch (ValidationException $exception) {
                // El error de `StoreProgramImage` (campo `file`) se informa en el campo `images`.
                throw ValidationException::withMessages(['images' => $exception->errors()['file'] ?? $exception->getMessage()]);
            }

            $stored[] = $path;

            $image = new SponsorImage;
            $image->event_id = $event->id;
            $image->forceFill(['sponsor_id' => $sponsor->id, 'path' => $path, 'position' => ++$position])->save();
        }
    }

    /**
     * Borra del disco los archivos que ya no se usan. Un fallo al borrar se registra y no deshace lo guardado.
     *
     * @param  list<string>  $paths
     */
    private function discardImages(Event $event, array $paths): void
    {
        foreach ($paths as $path) {
            try {
                app(DeleteProgramImage::class)->handle($event, $path);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
