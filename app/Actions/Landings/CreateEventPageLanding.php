<?php

declare(strict_types=1);

namespace App\Actions\Landings;

use App\Enums\LandingPage;
use App\Models\Event;
use App\Models\EventLanding;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Landings\LandingTemplate;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Crea la landing de una página pública del evento, la de patrocinadores o la de hospedajes (plan 041, CA-041-6), con la
 * plantilla de página (una portada) y SIN publicar: la página pública no existe hasta que alguien actualiza.
 *
 * Es idempotente: si la página ya tiene landing, devuelve esa sin tocarla. Se ejecuta en la organización DEL EVENTO y en una
 * transacción (se bloquea el evento para que dos aperturas simultáneas del editor no creen dos). Deja auditoría con
 * identificadores y sin contenido.
 *
 * @throws AuthorizationException si quien crea no tiene `events.manage` en la organización del evento
 */
final class CreateEventPageLanding
{
    use AuthorizesInOrganization;

    public function handle(User $actor, Event $event, LandingPage $page): EventLanding
    {
        $organization = Organization::query()->findOrFail($event->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $event, $page): EventLanding {
            $this->authorizeActor($actor, 'updateLanding', $event);

            return DB::transaction(function () use ($actor, $event, $page): EventLanding {
                Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

                $existing = EventLanding::query()->where('event_id', $event->id)->where('page', $page->value)->first();

                if ($existing !== null) {
                    return $existing;
                }

                $landing = new EventLanding;
                $landing->event_id = $event->id;
                $landing->forceFill([
                    'page' => $page->value,
                    'draft_blocks' => LandingTemplate::pageBlocks($event, $page),
                    'published_blocks' => null,
                    'version' => 1,
                ])->save();

                activity()
                    ->causedBy($actor)
                    ->performedOn($landing)
                    ->event('landing_created')
                    ->withProperties([
                        'organization_id' => $landing->organization_id,
                        'event_id' => $event->id,
                        'landing_id' => $landing->id,
                        'page' => $page->value,
                    ])
                    ->log('landing_created');

                return $landing;
            });
        });
    }
}
