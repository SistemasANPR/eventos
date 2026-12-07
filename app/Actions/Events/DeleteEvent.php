<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Deletion\DeletionConfirmation;
use App\Support\Deletion\EventEraser;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina de forma definitiva un evento con todo su contenido (plan 037, DA-1 a DA-5): convocatorias, propuestas
 * con sus participantes y archivos, landings, programa, hospedaje, patrocinadores, formularios y el resto. Solo
 * `org_admin` (`events.delete`) y con confirmación: se escribe el nombre del evento (o `ELIMINAR` si es largo). Una
 * transacción: si algo falla no queda nada a medias; los archivos se borran del disco tras confirmarla.
 *
 * Un evento con un aviso de privacidad PUBLICADO no se elimina: ese aviso es evidencia legal inmutable (la base de
 * datos impide borrarlo) y la propuesta guarda el consentimiento que le dio a esa versión. Hay que archivarlo.
 *
 * @throws AuthorizationException si quien elimina no tiene `events.delete` en la organización del evento
 * @throws ValidationException campo `confirmation` si no coincide; campo `event` si tiene un aviso publicado
 */
final class DeleteEvent
{
    use AuthorizesInOrganization;

    public function __construct(private readonly EventEraser $eraser) {}

    /** @return array<string, int> filas borradas por tipo */
    public function handle(User $actor, Event $event, mixed $confirmation): array
    {
        $organization = Organization::query()->findOrFail($event->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $event, $confirmation): array {
            $this->authorizeActor($actor, 'delete', $event);

            DeletionConfirmation::check(DeletionConfirmation::forEvent($event), $confirmation);

            if (EventEraser::publishedNotices($event) > 0) {
                throw ValidationException::withMessages(['event' => __('deletion.errors.published_notice')]);
            }

            $result = DB::transaction(function () use ($actor, $event) {
                $result = $this->eraser->erase($event);

                activity()
                    ->causedBy($actor)
                    ->performedOn($event)
                    ->event('event_deleted')
                    ->withProperties([
                        'organization_id' => $event->organization_id,
                        'event_id' => $event->id,
                        'deleted' => $result->counts,
                    ])
                    ->log('event_deleted');

                return $result;
            });

            $result->files->sweep();

            return $result->counts;
        });
    }
}
