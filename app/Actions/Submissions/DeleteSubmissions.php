<?php

declare(strict_types=1);

namespace App\Actions\Submissions;

use App\Models\Organization;
use App\Models\Submission;
use App\Models\User;
use App\Support\Auth\AuthorizesInOrganization;
use App\Support\Deletion\DeletionConfirmation;
use App\Support\Deletion\ErasureResult;
use App\Support\Deletion\SubmissionEraser;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina de forma definitiva varias propuestas a la vez (acción masiva del listado; plan 037, DA-1). Igual que
 * {@see DeleteSubmission}, en una sola transacción: o se borran todas o ninguna. La confirmación es la palabra `ELIMINAR`.
 * Los identificadores que no son de la organización no existen para esta Action: se ignoran y no se borran.
 *
 * @throws AuthorizationException si quien elimina no tiene `submissions.delete` en la organización
 * @throws ValidationException (campo `confirmation`) si la confirmación no coincide
 */
final class DeleteSubmissions
{
    use AuthorizesInOrganization;

    /** Tope de una sola operación, para no mantener una transacción enorme. */
    public const MAX = 200;

    public function __construct(private readonly SubmissionEraser $eraser) {}

    /**
     * @param  list<string>  $ids
     * @return array<string, int> filas borradas por tipo
     */
    public function handle(User $actor, Organization $organization, array $ids, mixed $confirmation): array
    {
        return CurrentOrganization::run($organization, function () use ($actor, $organization, $ids, $confirmation): array {
            $this->authorizeActor($actor, 'deleteMany', Submission::class);

            DeletionConfirmation::check(DeletionConfirmation::forMany(), $confirmation);

            $ids = array_values(array_unique($ids));

            if (count($ids) > self::MAX) {
                throw ValidationException::withMessages(['ids' => __('deletion.errors.too_many', ['max' => self::MAX])]);
            }

            $submissions = Submission::query()->whereIn('id', $ids)->get();

            foreach ($submissions as $submission) {
                $this->authorizeActor($actor, 'delete', $submission);
            }

            if ($submissions->isEmpty()) {
                return [];
            }

            $found = $submissions->pluck('id')->all();

            $result = DB::transaction(function () use ($actor, $organization, $submissions, $found): ErasureResult {
                $result = $this->eraser->erase(static fn (): Builder => Submission::query()->withTrashed()->whereIn('id', $found));

                activity()
                    ->causedBy($actor)
                    ->event('submissions_deleted')
                    ->withProperties([
                        'organization_id' => $organization->id,
                        'submission_ids' => $found,
                        'event_ids' => $submissions->pluck('event_id')->unique()->values()->all(),
                        'deleted' => $result->counts,
                    ])
                    ->log('submissions_deleted');

                return $result;
            });

            $result->files->sweep();

            return $result->counts;
        });
    }
}
