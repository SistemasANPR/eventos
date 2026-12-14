<?php

declare(strict_types=1);

namespace App\Actions\Landings;

use App\Models\Event;
use App\Models\LandingTemplate;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Landings\LandingBlocks;
use App\Support\Landings\LandingTemplateTree;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Los bloques de una plantilla guardada, listos para que el editor los inserte en el borrador (plan 038, F5, DA-12, CA-038-44). No
 * escribe nada: el editor los pone en el borrador y quedan como cambio sin guardar. Cada inserción lleva identificadores nuevos
 * (insertar dos veces la misma plantilla no repite ninguno). Una plantilla de otra organización no se ve: `ModelNotFoundException`.
 *
 * @throws AuthorizationException si quien la usa no tiene `events.manage` en la organización del evento
 * @throws ModelNotFoundException si la plantilla no existe en la organización
 */
final class ApplyLandingTemplate
{
    use AuthorizesInOrganization;

    /** @return list<array<string, mixed>> bloques con la forma del editor (`LandingBlockDraft[]`) */
    public function handle(User $actor, Event $event, string $templateId): array
    {
        $organization = Organization::query()->findOrFail($event->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $event, $templateId): array {
            $this->authorizeActor($actor, 'manageLandingTemplates', $event);

            $template = LandingTemplate::query()->whereKey($templateId)->firstOrFail();
            $blocks = LandingBlocks::forEditor($template->blocks, $event->offeredLocales(), static fn (string $id): ?string => null);

            return LandingTemplateTree::withFreshIds($blocks);
        });
    }
}
