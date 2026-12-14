<?php

declare(strict_types=1);

namespace App\Actions\Lodgings;

use App\Enums\ProgramImageType;
use App\Models\Event;
use App\Models\ExtraFieldDefinition;
use App\Models\Lodging;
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
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Da de alta un hospedaje en un evento (plan 030, CA-030-1, CA-030-2, CA-030-14). Solo el nombre es obligatorio;
 * el enlace de reserva debe ser http o https. Las imágenes (`images`, hasta 10) se guardan por su contenido en el
 * disco `media`. Sin orden explícito, queda al final de la lista. Se ejecuta en la organización DEL EVENTO, en una
 * transacción, y audita con identificadores. `extra_fields` trae las respuestas a las preguntas del formulario del evento (ver `ExtraFields`). Si algo falla, no queda ningún archivo huérfano.
 *
 * @throws AuthorizationException si quien crea no tiene `lodgings.manage` en la organización del evento
 * @throws ValidationException si los datos no cumplen `LodgingRules` o alguna imagen no es aceptable
 */
final class CreateLodging
{
    use AuthorizesInOrganization, StoresLodgingImages;

    /** @param  array<string, mixed>  $data */
    public function handle(User $actor, Event $event, array $data): Lodging
    {
        $organization = Organization::query()->findOrFail($event->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $event, $data): Lodging {
            $this->authorizeActor($actor, 'create', Lodging::class, $event);

            $stored = [];

            try {
                return DB::transaction(function () use ($actor, $event, $data, &$stored): Lodging {
                    // Se bloquea el evento para que dos altas simultáneas no tomen el mismo orden.
                    Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

                    // El formulario del evento decide qué se pide: lo oculto no se guarda y lo obligatorio se exige.
                    $form = FormFields::fixed($event, ExtraFieldDefinition::SCOPE_LODGING);
                    $data = LodgingRules::visibleOnly($data, $form);

                    $validated = Validator::make(LodgingRules::trimmed($data), LodgingRules::rules($form), [], LodgingRules::attributes($form))->validate();
                    $attributes = LodgingRules::forStorage($validated);
                    $attributes['position'] ??= ((int) Lodging::query()->where('event_id', $event->id)->max('position')) + 1;

                    $files = $this->uploadedImages($data);
                    $this->assertWithinLimit(0, count($files));

                    if (($form['images']['required'] ?? false) && $files === []) {
                        throw ValidationException::withMessages(['images' => __('form_questions.errors.file_required', ['label' => $form['images']['label']])]);
                    }

                    $logo = $data['logo'] ?? null;

                    if (($form['logo']['required'] ?? false) && ! $logo instanceof UploadedFile) {
                        throw ValidationException::withMessages(['logo' => __('form_questions.errors.file_required', ['label' => $form['logo']['label']])]);
                    }

                    if ($logo instanceof UploadedFile) {
                        $stored[] = $attributes['logo_path'] = $this->storeLogo($logo, $event);
                    }

                    $unused = [];
                    $attributes['extra_fields'] = ExtraFields::resolve(
                        $event, ExtraFieldDefinition::SCOPE_LODGING, ProgramImageType::LodgingImage, is_array($data['extra_fields'] ?? null) ? $data['extra_fields'] : null, null, null, $stored, $unused,
                    ) ?: null;

                    $lodging = new Lodging;
                    $lodging->event_id = $event->id;
                    $lodging->forceFill($attributes)->save();

                    $this->attachImages($lodging, $event, $files, $stored);

                    activity()
                        ->causedBy($actor)
                        ->performedOn($lodging)
                        ->event('lodging_created')
                        ->withProperties([
                            'organization_id' => $lodging->organization_id,
                            'event_id' => $event->id,
                            'lodging_id' => $lodging->id,
                            'images' => count($files),
                        ])
                        ->log('lodging_created');

                    return $lodging;
                });
            } catch (Throwable $exception) {
                $this->discardImages($event, $stored);

                throw $exception;
            }
        });
    }
}
