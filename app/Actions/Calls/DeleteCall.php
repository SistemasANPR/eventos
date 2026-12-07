<?php

declare(strict_types=1);

namespace App\Actions\Calls;

use App\Models\CallForSubmissions;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Deletion\CallEraser;
use App\Support\Deletion\DeletionConfirmation;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina de forma definitiva una convocatoria con sus propuestas (y todo lo de ellas), su landing y las reglas de
 * reparto de evaluadores que la nombran (plan 037, DA-1 a DA-4). Solo `org_admin` (`calls.delete`) y con confirmación:
 * se escribe el título de la convocatoria (o `ELIMINAR` si es largo). Los formularios, ejes y categorías del evento
 * se conservan. Una transacción; los archivos se borran del disco tras confirmarla. Auditoría con identificadores y
 * conteos, sin títulos ni datos personales.
 *
 * @throws AuthorizationException si quien elimina no tiene `calls.delete` en la organización de la convocatoria
 * @throws ValidationException (campo `confirmation`) si la confirmación no coincide
 */
final class DeleteCall
{
    use AuthorizesInOrganization;

    public function __construct(private readonly CallEraser $eraser) {}

    /** @return array<string, int> filas borradas por tipo */
    public function handle(User $actor, CallForSubmissions $call, mixed $confirmation): array
    {
        $organization = Organization::query()->findOrFail($call->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $call, $confirmation): array {
            $this->authorizeActor($actor, 'delete', $call);

            DeletionConfirmation::check(DeletionConfirmation::forCall($call), $confirmation);

            $result = DB::transaction(function () use ($actor, $call) {
                $result = $this->eraser->erase($call);

                activity()
                    ->causedBy($actor)
                    ->performedOn($call)
                    ->event('call_deleted')
                    ->withProperties([
                        'organization_id' => $call->organization_id,
                        'event_id' => $call->event_id,
                        'call_id' => $call->id,
                        'deleted' => $result->counts,
                    ])
                    ->log('call_deleted');

                return $result;
            });

            $result->files->sweep();

            return $result->counts;
        });
    }
}
