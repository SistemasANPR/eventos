<?php

declare(strict_types=1);

namespace App\Actions\Lodgings;

use App\Enums\ProgramImageType;
use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
use App\Models\LodgingImage;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Extras\ExtraFields;
use App\Support\Extras\FormFields;
use App\Support\Lodgings\LodgingRules;
use App\Support\Lodgings\StoresLodgingImages;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Edita un hospedaje (plan 030, CA-030-2, CA-030-3, CA-030-14, CA-030-15). Solo cambia las claves que llegan en
 * `$data`; la validación corre sobre la ficha ya combinada (el nombre sigue siendo obligatorio). `images` agrega
 * imágenes al final de la galería y `remove_images` (identificadores de imágenes de ESTE hospedaje; los ajenos se
 * ignoran) quita las indicadas; `extra_fields` (opcional) trae las respuestas a las preguntas del evento y `extra_remove` las fotos que se quitan (ver `ExtraFields`); el archivo de una imagen quitada se borra DESPUÉS de confirmar la transacción. Se
 * ejecuta en la organización DEL HOSPEDAJE y audita qué campos cambiaron (nombres de campo, sin los valores).
 *
 * @throws AuthorizationException si quien edita no tiene `lodgings.manage` en la organización del hospedaje
 * @throws ValidationException si los datos no cumplen `LodgingRules`, alguna imagen no es aceptable o la galería excede el tope
 */
final class UpdateLodging
{
    use AuthorizesInOrganization, StoresLodgingImages;

    /** @param  array<string, mixed>  $data */
    public function handle(User $actor, Lodging $lodging, array $data): Lodging
    {
        $organization = Organization::query()->findOrFail($lodging->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $lodging, $data): Lodging {
            $this->authorizeActor($actor, 'update', $lodging);

            $event = Event::query()->findOrFail($lodging->event_id);
            $stored = [];
            $removedPaths = [];

            try {
                $lodging = DB::transaction(function () use ($actor, $lodging, $event, $data, &$stored, &$removedPaths): Lodging {
                    $lodging->refresh();

                    // El formulario del evento decide qué se pide: lo oculto no cambia y lo obligatorio se exige.
                    $form = FormFields::fixed($event, ExtraFieldDefinition::SCOPE_LODGING);
                    $data = LodgingRules::visibleOnly($data, $form);

                    $given = LodgingRules::trimmed($data);
                    $validated = Validator::make(
                        [
                            ...$lodging->only([...LodgingRules::TEXT_FIELDS, 'stars', 'amenities', 'position']),
                            'rate_valid_until' => $lodging->rate_valid_until?->format('Y-m-d'),
                            ...$given,
                        ],
                        LodgingRules::rules($form),
                        [],
                        LodgingRules::attributes($form),
                    )->validate();

                    $attributes = LodgingRules::forStorage(array_intersect_key($validated, $given));

                    // Sin la clave, las respuestas a las preguntas del evento no cambian; con ella, se aplican (ver `ExtraFields`).
                    if (array_key_exists('extra_fields', $data)) {
                        $attributes['extra_fields'] = ExtraFields::resolve(
                            $event, ExtraFieldDefinition::SCOPE_LODGING, ProgramImageType::LodgingImage, is_array($data['extra_fields']) ? $data['extra_fields'] : null,
                            is_array($data['extra_remove'] ?? null) ? $data['extra_remove'] : null, $lodging->extra_fields, $stored, $removedPaths,
                        ) ?: null;
                    }

                    $logo = $data['logo'] ?? null;
                    $removesLogo = ($data['remove_logo'] ?? false) === true && $lodging->logo_path !== null;
                    $logoChanged = false;

                    if ($logo instanceof UploadedFile) {
                        $stored[] = $attributes['logo_path'] = $this->storeLogo($logo, $event);

                        if ($lodging->logo_path !== null) {
                            $removedPaths[] = $lodging->logo_path;
                        }

                        $logoChanged = true;
                    } elseif ($removesLogo) {
                        $removedPaths[] = (string) $lodging->logo_path;
                        $attributes['logo_path'] = null;
                        $logoChanged = true;
                    }

                    $keepsLogo = $logo instanceof UploadedFile || ($lodging->logo_path !== null && ! $removesLogo);

                    if (($form['logo']['required'] ?? false) && ! $keepsLogo) {
                        throw ValidationException::withMessages(['logo' => __('form_questions.errors.file_required', ['label' => $form['logo']['label']])]);
                    }

                    $lodging->forceFill($attributes)->save();
                    $changed = array_values(array_diff(array_keys($lodging->getChanges()), ['logo_path', 'updated_at']));

                    if ($logoChanged) {
                        $changed[] = 'logo';
                    }

                    $removeIds = array_values(array_filter(
                        is_array($data['remove_images'] ?? null) ? $data['remove_images'] : [],
                        static fn (mixed $id): bool => is_string($id) && Str::isUuid($id),
                    ));
                    $toRemove = $removeIds === []
                        ? collect()
                        : LodgingImage::query()->where('lodging_id', $lodging->id)->whereKey($removeIds)->get();
                    $files = $this->uploadedImages($data);

                    $remaining = LodgingImage::query()->where('lodging_id', $lodging->id)->count() - $toRemove->count();

                    $this->assertWithinLimit($remaining, count($files));

                    if (($form['images']['required'] ?? false) && $remaining + count($files) < 1) {
                        throw ValidationException::withMessages(['images' => __('form_questions.errors.file_required', ['label' => $form['images']['label']])]);
                    }

                    foreach ($toRemove as $image) {
                        $removedPaths[] = $image->path;
                        $image->delete();
                    }

                    $this->attachImages($lodging, $event, $files, $stored);

                    if ($toRemove->isNotEmpty() || $files !== []) {
                        $changed[] = 'images';
                    }

                    activity()
                        ->causedBy($actor)
                        ->performedOn($lodging)
                        ->event('lodging_updated')
                        ->withProperties([
                            'organization_id' => $lodging->organization_id,
                            'event_id' => $lodging->event_id,
                            'lodging_id' => $lodging->id,
                            'changed' => $changed,
                        ])
                        ->log('lodging_updated');

                    return $lodging;
                });
            } catch (Throwable $exception) {
                $this->discardImages($event, $stored);

                throw $exception;
            }

            $this->discardImages($event, $removedPaths);

            return $lodging;
        });
    }
}
