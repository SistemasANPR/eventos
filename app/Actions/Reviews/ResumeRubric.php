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
 * Reanuda una rúbrica en pausa (plan 042): vuelve a publicada con la misma versión y los mismos criterios, y
 * el evaluador puede calificar de nuevo con lo que ya había guardado. Se ejecuta en la organización DE LA
 * RÚBRICA, con la fila bloqueada. Queda auditado con el estado anterior y el nuevo.
 *
 * @throws AuthorizationException si quien reanuda no tiene `rubrics.manage` en la organización de la rúbrica
 * @throws ValidationException si la rúbrica no está en pausa
 */
final class ResumeRubric
{
    use AuthorizesInOrganization;

    public function handle(User $actor, Rubric $rubric): Rubric
    {
        $organization = Organization::query()->findOrFail($rubric->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $rubric): Rubric {
            $this->authorizeActor($actor, 'resume', $rubric);

            return DB::transaction(function () use ($actor, $rubric): Rubric {
                $current = Rubric::query()->whereKey($rubric->id)->lockForUpdate()->firstOrFail();

                if ($current->status !== RubricStatus::Paused) {
                    throw ValidationException::withMessages(['status' => __('reviews.only_paused_can_be_resumed')]);
                }

                $current->forceFill(['status' => RubricStatus::Published])->save();

                activity()
                    ->causedBy($actor)
                    ->performedOn($current)
                    ->event('rubric_resumed')
                    ->withProperties([
                        'organization_id' => $current->organization_id,
                        'event_id' => $current->event_id,
                        'version' => $current->version,
                        'old' => ['status' => RubricStatus::Paused->value],
                        'new' => ['status' => RubricStatus::Published->value],
                    ])
                    ->log('rubric_resumed');

                return $current;
            });
        });
    }
}
