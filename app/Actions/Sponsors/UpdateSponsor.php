<?php

declare(strict_types=1);

namespace App\Actions\Sponsors;

use App\Enums\ProgramImageType;
use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\SponsorImage;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Extras\ExtraFields;
use App\Support\Extras\FormFields;
use App\Support\Sponsors\SponsorRules;
use App\Support\Sponsors\StoresSponsorDocuments;
use App\Support\Sponsors\StoresSponsorImages;
use App\Support\Sponsors\StoresSponsorLogo;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Edita un patrocinador (plan 030, CA-030-5, CA-030-6). Solo cambia las claves que llegan en `$data`; la
 * validación corre sobre la ficha ya combinada. `logo` reemplaza el logotipo y `remove_logo` lo quita; el
 * archivo anterior se borra DESPUÉS de confirmar la transacción. `extra_fields` (opcional) trae las respuestas a las preguntas del evento y `extra_remove` las fotos que se quitan (ver `ExtraFields`).
 * Se ejecuta en la organización DEL PATROCINADOR
 * y audita qué campos cambiaron (nombres de campo, sin los valores).
 *
 * @throws AuthorizationException si quien edita no tiene `sponsors.manage` en la organización del patrocinador
 * @throws ValidationException si los datos no cumplen `SponsorRules` o el logotipo no es aceptable
 */
final class UpdateSponsor
{
    use AuthorizesInOrganization, StoresSponsorDocuments, StoresSponsorImages, StoresSponsorLogo;

    /** @param  array<string, mixed>  $data */
    public function handle(User $actor, Sponsor $sponsor, array $data): Sponsor
    {
        $organization = Organization::query()->findOrFail($sponsor->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $sponsor, $data): Sponsor {
            $this->authorizeActor($actor, 'update', $sponsor);

            $event = Event::query()->findOrFail($sponsor->event_id);
            $storedLogo = null;
            $replacedLogo = null;
            $storedExtras = [];
            $removedExtras = [];
            $storedImages = [];
            $removedImages = [];

            try {
                $sponsor = DB::transaction(function () use ($actor, $sponsor, $event, $data, &$storedLogo, &$replacedLogo, &$storedExtras, &$removedExtras, &$storedImages, &$removedImages): Sponsor {
                    $sponsor->refresh();

                    // El formulario del evento decide qué se pide: lo oculto no cambia y lo obligatorio se exige.
                    $form = FormFields::fixed($event, ExtraFieldDefinition::SCOPE_SPONSOR);
                    $data = SponsorRules::visibleOnly($data, $form);

                    $given = SponsorRules::trimmed($data);
                    $validated = Validator::make(
                        [...$sponsor->only([...SponsorRules::TEXT_FIELDS, 'sponsor_category_id', 'image_consent', 'position']), ...$given],
                        SponsorRules::rules($event->id, $form),
                        [],
                        SponsorRules::attributes($form),
                    )->validate();

                    $attributes = SponsorRules::forStorage(array_intersect_key($validated, $given));
                    $logo = $data['logo'] ?? null;
                    $logoChanged = false;

                    if ($logo instanceof UploadedFile) {
                        $storedLogo = $this->storeLogo($logo, $event);
                        $replacedLogo = $sponsor->logo_path;
                        $attributes['logo_path'] = $storedLogo;
                        $logoChanged = true;
                    } elseif (($data['remove_logo'] ?? false) === true && $sponsor->logo_path !== null) {
                        $replacedLogo = $sponsor->logo_path;
                        $attributes['logo_path'] = null;
                        $logoChanged = true;
                    }

                    $keepsLogo = $logo instanceof UploadedFile || ($sponsor->logo_path !== null && ($data['remove_logo'] ?? false) !== true);

                    if (($form['logo']['required'] ?? false) && ! $keepsLogo) {
                        throw ValidationException::withMessages(['logo' => __('form_questions.errors.file_required', ['label' => $form['logo']['label']])]);
                    }

                    $documents = $this->documentAttributes($sponsor, $data, $form, $event, $storedImages, $removedImages);
                    $attributes += $documents;

                    // Sin la clave, las respuestas a las preguntas del evento no cambian; con ella, se aplican (ver `ExtraFields`).
                    if (array_key_exists('extra_fields', $data)) {
                        $attributes['extra_fields'] = ExtraFields::resolve(
                            $event, ExtraFieldDefinition::SCOPE_SPONSOR, ProgramImageType::SponsorLogo, is_array($data['extra_fields']) ? $data['extra_fields'] : null,
                            is_array($data['extra_remove'] ?? null) ? $data['extra_remove'] : null, $sponsor->extra_fields, $storedExtras, $removedExtras,
                        ) ?: null;
                    }

                    $sponsor->forceFill($attributes)->save();

                    $changed = array_values(array_diff(array_keys($sponsor->getChanges()), ['logo_path', 'updated_at']));

                    $changed = array_values(array_diff($changed, ['logo_dark_path', 'brochure_path']));
                    $changed = [...$changed, ...array_map(static fn (string $column): string => str_replace('_path', '', $column), array_keys($documents))];

                    if ($logoChanged) {
                        $changed[] = 'logo';
                    }

                    $removeIds = array_values(array_filter(
                        is_array($data['remove_images'] ?? null) ? $data['remove_images'] : [],
                        static fn (mixed $id): bool => is_string($id) && Str::isUuid($id),
                    ));
                    // Solo las imágenes de ESTE patrocinador: un identificador ajeno se ignora.
                    $toRemove = $removeIds === []
                        ? collect()
                        : SponsorImage::query()->where('sponsor_id', $sponsor->id)->whereKey($removeIds)->get();
                    $files = $this->uploadedImages($data);
                    $remaining = SponsorImage::query()->where('sponsor_id', $sponsor->id)->count() - $toRemove->count();

                    $this->assertWithinLimit($remaining, count($files));

                    if (($form['images']['required'] ?? false) && $remaining + count($files) < 1) {
                        throw ValidationException::withMessages(['images' => __('form_questions.errors.file_required', ['label' => $form['images']['label']])]);
                    }

                    foreach ($toRemove as $image) {
                        $removedImages[] = $image->path;
                        $image->delete();
                    }

                    $this->attachImages($sponsor, $event, $files, $storedImages);

                    if ($toRemove->isNotEmpty() || $files !== []) {
                        $changed[] = 'images';
                    }

                    activity()
                        ->causedBy($actor)
                        ->performedOn($sponsor)
                        ->event('sponsor_updated')
                        ->withProperties([
                            'organization_id' => $sponsor->organization_id,
                            'event_id' => $sponsor->event_id,
                            'sponsor_id' => $sponsor->id,
                            'changed' => $changed,
                        ])
                        ->log('sponsor_updated');

                    return $sponsor;
                });
            } catch (Throwable $exception) {
                if ($storedLogo !== null) {
                    $this->discardLogo($event, $storedLogo);
                }

                ExtraFields::discard($event, $storedExtras);
                $this->discardImages($event, $storedImages);

                throw $exception;
            }

            if ($replacedLogo !== null) {
                $this->discardLogo($event, $replacedLogo);
            }

            ExtraFields::discard($event, $removedExtras);
            $this->discardImages($event, $removedImages);

            return $sponsor;
        });
    }
}
