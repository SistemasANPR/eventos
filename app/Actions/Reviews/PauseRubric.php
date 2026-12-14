<?php

declare(strict_types=1);

namespace App\Actions\Reviews;

use App\Enums\RubricStatus;
use App\Models\Organization;
use App\Models\Rubric;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pone en pausa una rúbrica publicada (plan 042, DA-1): mientras dure, el evaluador no puede enviar ni guardar
 * borradores con ella, pero sus criterios, versión y evaluaciones ya registradas no cambian. Se ejecuta en la
 * organización DE LA RÚBRICA, con la fila bloqueada para que dos peticiones no pausen dos veces. Queda
 * auditado con el estado anterior y el nuevo.
 *
 * @throws AuthorizationException si quien pausa no tiene `rubrics.manage` en la organización de la rúbrica
 * @throws ValidationException si la rúbrica no está publicada
 */
final class PauseRubric
{
    use AuthorizesInOrganization;

    public function handle(User $actor, Rubric $rubric): Rubric
    {
        $organization = Organization::query()->findOrFail($rubric->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $rubric): Rubric {
            $this->authorizeActor($actor, 'pause', $rubric);

            return DB::transaction(function () use ($actor, $rubric): Rubric {
                $current = Rubric::query()->whereKey($rubric->id)->lockForUpdate()->firstOrFail();

                if ($current->status !== RubricStatus::Published) {
                    throw ValidationException::withMessages(['status' => __('reviews.only_published_can_be_paused')]);
                }

                $current->forceFill(['status' => RubricStatus::Paused])->save();

                activity()
                    ->causedBy($actor)
                    ->performedOn($current)
                    ->event('rubric_paused')
                    ->withProperties([
                        'organization_id' => $current->organization_id,
                        'event_id' => $current->event_id,
                        'version' => $current->version,
                        'old' => ['status' => RubricStatus::Published->value],
                        'new' => ['status' => RubricStatus::Paused->value],
                    ])
                    ->log('rubric_paused');

                return $current;
            });
        });
    }
}
