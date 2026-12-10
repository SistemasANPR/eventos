<?php

declare(strict_types=1);

namespace App\Actions\Landings;

use App\Enums\LandingBlockType;
use App\Models\Event;
use App\Models\LandingTemplate;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Landings\LandingBlocks;
use App\Support\Landings\LandingTemplateTree;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Guardar como plantilla» (plan 038, F5, DA-12, CA-038-44): guarda una sección o la landing completa para reutilizarla en los
 * eventos de la organización. El árbol se valida con las mismas reglas que un borrador y se **sanea**: sin imágenes (un archivo
 * pertenece a la landing donde se subió), sin el encabezado ni el pie del sitio, y sin bloques ligados a datos de un evento
 * (categorías de propuesta, patrocinadores de categorías elegidas). Los límites: nombre de 1 a 80 caracteres, 50 plantillas por
 * organización y el tamaño máximo de un borrador. Registra `landing_template_saved` (identificadores, sin contenido).
 *
 * @param  mixed  $blocks  bloques tal como llegan del editor (no se confía en ellos)
 *
 * @throws AuthorizationException si quien guarda no tiene `events.manage` en la organización del evento
 * @throws ValidationException si el nombre o los bloques no son válidos o se llegó al tope de plantillas
 */
final class SaveLandingTemplate
{
    use AuthorizesInOrganization;

    public function handle(User $actor, Event $event, string $name, string $scope, mixed $blocks): LandingTemplate
    {
        $organization = Organization::query()->findOrFail($event->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $event, $name, $scope, $blocks): LandingTemplate {
            $this->authorizeActor($actor, 'manageLandingTemplates', $event);

            $name = trim((string) preg_replace('/\s+/u', ' ', $name));

            if ($name === '' || mb_strlen($name) > LandingTemplate::MAX_NAME_LENGTH) {
                throw ValidationException::withMessages(['name' => __('landings.errors.template_name', ['max' => LandingTemplate::MAX_NAME_LENGTH])]);
            }

            if (! in_array($scope, [LandingTemplate::SCOPE_SECTION, LandingTemplate::SCOPE_LANDING], true)) {
                throw ValidationException::withMessages(['scope' => __('landings.errors.invalid')]);
            }

            $withoutChrome = is_array($blocks)
                ? array_values(array_filter($blocks, static fn (mixed $block): bool => ! is_array($block) || ! in_array($block['type'] ?? null, [LandingBlockType::SiteHeader->value, LandingBlockType::SiteFooter->value], true)))
                : $blocks;

            if ($withoutChrome === [] || ($scope === LandingTemplate::SCOPE_SECTION && is_array($withoutChrome) && count($withoutChrome) !== 1)) {
                throw ValidationException::withMessages(['blocks' => __('landings.errors.template_empty')]);
            }

            $clean = LandingBlocks::validate($event, $withoutChrome);

            if (LandingTemplateTree::isEventSpecific($clean)) {
                throw ValidationException::withMessages(['blocks' => __('landings.errors.template_event_specific')]);
            }

            $stored = LandingTemplateTree::withoutImages($clean);

            return DB::transaction(function () use ($actor, $name, $scope, $stored): LandingTemplate {
                // El conteo y el alta van juntos bajo un candado de la organización: dos guardados a la vez no pasan el tope.
                Organization::query()->whereKey(CurrentOrganization::id())->lockForUpdate()->sole();

                if (LandingTemplate::query()->count() >= LandingTemplate::MAX_PER_ORGANIZATION) {
                    throw ValidationException::withMessages(['name' => __('landings.errors.template_limit', ['max' => LandingTemplate::MAX_PER_ORGANIZATION])]);
                }

                $template = new LandingTemplate;
                $template->forceFill([
                    'organization_id' => CurrentOrganization::id(),
                    'name' => $name,
                    'scope' => $scope,
                    'blocks' => $stored,
                    'created_by' => $actor->id,
                ])->save();

                activity()
                    ->causedBy($actor)
                    ->performedOn($template)
                    ->event('landing_template_saved')
                    ->withProperties([
                        'organization_id' => $template->organization_id,
                        'template_id' => $template->id,
                        'scope' => $template->scope,
                    ])
                    ->log('landing_template_saved');

                return $template;
            });
        });
    }
}
