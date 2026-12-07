<?php

declare(strict_types=1);

namespace App\Support\Deletion;

use App\Models\EventActivity;
use App\Models\Review;
use App\Models\ReviewAnswer;
use App\Models\ReviewAssignment;
use App\Models\ReviewRevision;
use App\Models\Speaker;
use App\Models\Submission;
use App\Models\SubmissionAccessToken;
use App\Models\SubmissionFile;
use App\Models\SubmissionParticipant;
use App\Models\SubmissionStatusChange;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Borra de forma definitiva un conjunto de propuestas con todo lo que cuelga de ellas (plan 037, DA-2): evaluaciones
 * y sus respuestas, asignaciones, cambios de estado, enlaces de acceso del autor, participantes y archivos (filas; sus
 * archivos se borran del disco tras confirmar la transacción). Las claves foráneas son restrictivas, así que el
 * orden importa: de lo más dependiente a la propuesta. Quien lo llama abre la transacción y ya estableció el
 * contexto de la organización: todo va por modelos de Eloquent, acotado a ella.
 *
 * Lo que solo REFERENCIA a una propuesta (una actividad o un ponente creados desde ella) no se borra: pierde
 * la referencia.
 */
final class SubmissionEraser
{
    /**
     * @param  Closure(): Builder<Submission>  $ids  consulta que selecciona las propuestas (se llama varias veces)
     */
    public function erase(Closure $ids): ErasureResult
    {
        $result = new ErasureResult;

        $submissionIds = static fn (): Builder => Purge::including($ids())->select('id');
        $assignmentIds = static fn (): Builder => ReviewAssignment::query()->whereIn('submission_id', $submissionIds())->select('id');
        $reviewIds = static fn (): Builder => Purge::including(Review::query())->whereIn('review_assignment_id', $assignmentIds())->select('id');

        $result->files->addPrivate(Purge::including(SubmissionFile::query())->whereIn('submission_id', $submissionIds())->pluck('storage_path'));

        $result->add('review_answers', Purge::rows(ReviewAnswer::query()->whereIn('review_id', $reviewIds())));
        $result->add('review_history', Purge::rows(ReviewRevision::query()->whereIn('review_id', $reviewIds())));
        $result->add('reviews', Purge::rows(Review::query()->whereIn('review_assignment_id', $assignmentIds())));
        $result->add('review_assignments', Purge::rows(ReviewAssignment::query()->whereIn('submission_id', $submissionIds())));
        $result->add('status_changes', Purge::rows(SubmissionStatusChange::query()->whereIn('submission_id', $submissionIds())));
        $result->add('access_tokens', Purge::rows(SubmissionAccessToken::query()->whereIn('submission_id', $submissionIds())));
        $result->add('participants', Purge::rows(SubmissionParticipant::query()->whereIn('submission_id', $submissionIds())));
        $result->add('files', Purge::rows(SubmissionFile::query()->whereIn('submission_id', $submissionIds())));

        Purge::including(EventActivity::query())->whereIn('submission_id', $submissionIds())->update(['submission_id' => null]);
        Purge::including(Speaker::query())->whereIn('created_by_submission_id', $submissionIds())->update(['created_by_submission_id' => null]);

        $result->add('submissions', Purge::rows($ids()));

        return $result;
    }
}
