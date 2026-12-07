<?php

declare(strict_types=1);

namespace App\Support\Deletion;

use App\Models\CallForSubmissions;
use App\Models\Event;
use App\Models\EventActivity;
use App\Models\EventLanding;
use App\Models\Lodging;
use App\Models\Review;
use App\Models\ReviewAssignment;
use App\Models\Speaker;
use App\Models\Sponsor;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\SubmissionParticipant;
use App\Models\SubmissionStatusChange;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cuánto se borraría (plan 037, DA-3): los conteos que muestra la advertencia antes de eliminar. Son lecturas, no
 * borran nada, y sirven con el contexto de la organización en curso. Clave = texto de `deletion.counts.*`.
 */
final class DeletionSummary
{
    /** @return array<string, int> */
    public static function forSubmission(Submission $submission): array
    {
        return self::forSubmissions([$submission->id]);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    public static function forSubmissions(array $ids): array
    {
        return self::ofSubmissions(static fn (): Builder => Submission::query()->whereIn('id', $ids));
    }

    /** @return array<string, int> */
    public static function forCall(CallForSubmissions $call): array
    {
        $counts = self::ofSubmissions(static fn (): Builder => Submission::query()->where('call_for_submissions_id', $call->id));
        $counts['landings'] = EventLanding::query()->where('call_id', $call->id)->count();

        return $counts;
    }

    /** @return array<string, int> */
    public static function forEvent(Event $event): array
    {
        $counts = self::ofSubmissions(static fn (): Builder => Submission::query()->where('event_id', $event->id));

        $counts['calls'] = CallForSubmissions::query()->where('event_id', $event->id)->count();
        $counts['landings'] = EventLanding::query()->where('event_id', $event->id)->count();
        $counts['speakers'] = Speaker::query()->where('event_id', $event->id)->count();
        $counts['activities'] = EventActivity::query()->where('event_id', $event->id)->count();
        $counts['lodgings'] = Lodging::query()->where('event_id', $event->id)->count();
        $counts['sponsors'] = Sponsor::query()->where('event_id', $event->id)->count();

        return $counts;
    }

    /**
     * @param  Closure(): Builder<Submission>  $submissions  las propuestas (se llama varias veces)
     * @return array<string, int>
     */
    private static function ofSubmissions(Closure $submissions): array
    {
        $ids = static fn (): Builder => $submissions()->select('id');
        $assignments = static fn (): Builder => ReviewAssignment::query()->whereIn('submission_id', $ids())->select('id');

        return [
            'submissions' => $submissions()->count(),
            'participants' => SubmissionParticipant::query()->whereIn('submission_id', $ids())->count(),
            'files' => SubmissionFile::query()->whereIn('submission_id', $ids())->count(),
            'assignments' => ReviewAssignment::query()->whereIn('submission_id', $ids())->count(),
            'reviews' => Review::query()->whereIn('review_assignment_id', $assignments())->count(),
            'status_changes' => SubmissionStatusChange::query()->whereIn('submission_id', $ids())->count(),
        ];
    }
}
