<?php

declare(strict_types=1);

namespace App\Actions\Submissions;

use App\Models\Organization;
use App\Models\Submission;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Deletion\DeletionConfirmation;
use App\Support\Deletion\SubmissionEraser;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina de forma definitiva una propuesta con sus participantes, archivos, evaluaciones, asignaciones, cambios de
 * estado y enlaces de acceso (plan 037, DA-1 a DA-4). Solo `org_admin` (`submissions.delete`) y con confirmación:
 * quien elimina escribe el título de la propuesta (o `ELIMINAR` si es largo). Una transacción: si algo falla no queda
 * nada a medias. Los archivos se borran del disco tras confirmarla. Deja auditoría con identificadores y conteos, sin
 * título ni datos de las personas.
 *
 * @throws AuthorizationException si quien elimina no tiene `submissions.delete` en la organización de la propuesta
 * @throws ValidationException (campo `confirmation`) si la confirmación no coincide
 */
final class DeleteSubmission
{
    use AuthorizesInOrganization;

    public function __construct(private readonly SubmissionEraser $eraser) {}

    /** @return array<string, int> filas borradas por tipo */
    public function handle(User $actor, Submission $submission, mixed $confirmation): array
    {
        $organization = Organization::query()->findOrFail($submission->organization_id);

        return CurrentOrganization::run($organization, function () use ($actor, $submission, $confirmation): array {
            $this->authorizeActor($actor, 'delete', $submission);

            DeletionConfirmation::check(DeletionConfirmation::forSubmission($submission), $confirmation);

            $result = DB::transaction(function () use ($actor, $submission) {
                $result = $this->eraser->erase(static fn (): Builder => Submission::query()->withTrashed()->whereKey($submission->id));

                activity()
                    ->causedBy($actor)
                    ->performedOn($submission)
                    ->event('submission_deleted')
                    ->withProperties([
                        'organization_id' => $submission->organization_id,
                        'event_id' => $submission->event_id,
                        'call_id' => $submission->call_for_submissions_id,
                        'submission_id' => $submission->id,
                        'deleted' => $result->counts,
                    ])
                    ->log('submission_deleted');

                return $result;
            });

            $result->files->sweep();

            return $result->counts;
        });
    }
}
