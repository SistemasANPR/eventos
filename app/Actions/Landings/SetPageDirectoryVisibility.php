<?php

declare(strict_types=1);

namespace App\Actions\Landings;

use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;

/**
 * Muestra u oculta el directorio de registrados bajo la landing de una página pública (plan 041, CA-041-6): con el directorio
 * apagado, la página pública enseña solo la landing. No cambia la versión ni el contenido de los bloques.
 *
 * @throws AuthorizationException si quien lo cambia no tiene `events.manage` en la organización del evento
 */
final class SetPageDirectoryVisibility
{
    use AuthorizesInOrganization;

    public function handle(User $actor, EventLanding $landing, bool $show): EventLanding
    {
        if (! $landing->isForPage()) {
            throw new LogicException('Solo la landing de una página tiene directorio.');
        }

        $event = Event::query()->withoutGlobalScopes()->findOrFail($landing->event_id);
        $organization = Organization::query()->findOrFail($event->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $landing, $event, $show): EventLanding {
            $this->authorizeActor($actor, 'updateLanding', $event);

            $landing->forceFill(['show_directory' => $show])->save();

            return $landing;
        });
    }
}
