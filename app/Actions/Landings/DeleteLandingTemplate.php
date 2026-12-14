<?php

declare(strict_types=1);

namespace App\Actions\Landings;

use App\Models\Event;
use App\Models\LandingTemplate;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Elimina una plantilla guardada (plan 038, F5, DA-12, CA-038-44). Lo ya insertado en una landing no cambia: la plantilla se copia al
 * insertarla. Una plantilla de otra organización no se ve (filtro de organización): `ModelNotFoundException`, sin pista de que
 * existe. Registra `landing_template_deleted` (identificadores, sin contenido).
 *
 * @throws AuthorizationException si quien elimina no tiene `events.manage` en la organización del evento
 * @throws ModelNotFoundException si la plantilla no existe en la organización
 */
final class DeleteLandingTemplate
{
    use AuthorizesInOrganization;

    public function handle(User $actor, Event $event, string $templateId): void
    {
        $organization = Organization::query()->findOrFail($event->organization_id);

        CurrentOrganization::run($organization, function () use ($actor, $event, $templateId): void {
            $this->authorizeActor($actor, 'manageLandingTemplates', $event);

            $template = LandingTemplate::query()->whereKey($templateId)->firstOrFail();
            $template->delete();

            activity()
                ->causedBy($actor)
                ->event('landing_template_deleted')
                ->withProperties(['organization_id' => $template->organization_id, 'template_id' => $template->id])
                ->log('landing_template_deleted');
        });
    }
}
