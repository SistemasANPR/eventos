<?php

declare(strict_types=1);

namespace App\Support\Reviews;

use App\Enums\RubricStatus;
use App\Models\Rubric;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rúbrica con que se evalúa hoy un tipo de propuesta (plan 011, DA-2): la versión vigente más reciente
 * del evento y del tipo, con sus criterios en orden. Una versión nueva publicada pasa a ser la vigente;
 * las evaluaciones ya hechas conservan la versión con que se hicieron. Exige la organización en contexto.
 *
 * Es el ÚNICO lugar que decide qué versiones pueden ser la vigente (plan 042, DA-3): la vigente es la de
 * mayor versión entre las publicadas Y las pausadas. Si está en pausa, se devuelve igual (quien la use
 * decide qué hacer con `isPaused()`): una versión antigua publicada nunca pasa a ser la vigente porque se
 * pausó la nueva. El modo ciego, la cobertura y la evaluación lo usan en vez de repetir su consulta.
 */
final class PublishedRubrics
{
    public static function latestFor(string $eventId, string $submissionTypeId): ?Rubric
    {
        return self::candidates($eventId)
            ->where('submission_type_id', $submissionTypeId)
            ->with('criteria')
            ->first();
    }

    /**
     * Versiones que pueden ser la vigente de un evento, de la más reciente a la más antigua: la primera de
     * cada tipo es la vigente.
     *
     * @return Builder<Rubric>
     */
    public static function candidates(string $eventId): Builder
    {
        return Rubric::query()
            ->where('event_id', $eventId)
            ->whereIn('status', array_map(static fn (RubricStatus $status): string => $status->value, [RubricStatus::Published, RubricStatus::Paused]))
            ->orderByDesc('version');
    }
}
