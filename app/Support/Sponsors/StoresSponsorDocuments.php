<?php

declare(strict_types=1);

namespace App\Support\Sponsors;

use App\Actions\Program\StoreProgramImage;
use App\Enums\ProgramImageType;
use App\Models\Event;
use App\Models\Sponsor;
use App\Support\Extras\ExtraFields;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Los dos archivos recomendados de un patrocinador (plan 040, F4): el logotipo en versión oscura (imagen, mismas reglas
 * que el logotipo) y el folleto (PDF por su contenido, hasta 2 MB). Ambos van al disco `media`, con nombre generado por
 * el servidor. Lo usan `CreateSponsor` y `UpdateSponsor`; quien llama borra del disco `$stored` si algo falla y
 * `$removed` cuando la transacción se confirma.
 */
trait StoresSponsorDocuments
{
    /** Campo del formulario => columna, clave que quita el archivo y si es PDF. */
    private const DOCUMENTS = [
        'logo_dark' => ['column' => 'logo_dark_path', 'remove' => 'remove_logo_dark', 'pdf' => false],
        'brochure' => ['column' => 'brochure_path', 'remove' => 'remove_brochure', 'pdf' => true],
    ];

    /**
     * Columnas que cambian por los archivos que trae `$data`; sin la clave del archivo, el actual no cambia. Un campo
     * oculto ya no llega (`SponsorRules::visibleOnly`).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array{visible: bool, required: bool, label: string}>  $form
     * @param  list<string>  $stored  (por referencia) rutas guardadas ahora
     * @param  list<string>  $removed  (por referencia) rutas que quedan sin uso
     * @return array<string, string|null>
     *
     * @throws ValidationException
     */
    private function documentAttributes(?Sponsor $sponsor, array $data, array $form, Event $event, array &$stored, array &$removed): array
    {
        $attributes = [];

        foreach (self::DOCUMENTS as $field => $spec) {
            $file = $data[$field] ?? null;
            $current = $sponsor?->{$spec['column']};
            $removes = ($data[$spec['remove']] ?? false) === true && $current !== null;

            if ($file instanceof UploadedFile) {
                $path = $spec['pdf'] ? ExtraFields::storePdfDocument($file, $event, $field) : $this->storeDocumentImage($file, $event, $field);
                $stored[] = $attributes[$spec['column']] = $path;

                if ($current !== null) {
                    $removed[] = $current;
                }
            } elseif ($removes) {
                $removed[] = (string) $current;
                $attributes[$spec['column']] = null;
            }

            $keeps = $file instanceof UploadedFile || ($current !== null && ! $removes);

            if (($form[$field]['required'] ?? false) && ! $keeps) {
                throw ValidationException::withMessages([$field => __('form_questions.errors.file_required', ['label' => $form[$field]['label']])]);
            }
        }

        return $attributes;
    }

    private function storeDocumentImage(UploadedFile $file, Event $event, string $field): string
    {
        try {
            return app(StoreProgramImage::class)->handle($file, $event, ProgramImageType::SponsorLogo);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([$field => $exception->errors()['file'] ?? $exception->getMessage()]);
        }
    }
}
